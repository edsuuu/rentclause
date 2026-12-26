<?php

declare(strict_types=1);

namespace App\Gateways\Asaas;

use App\Domain\Money;
use App\Exceptions\GatewayException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use JsonException;
use LogicException;
use SensitiveParameter;

/**
 * Fala HTTP com o Asaas, API v3. Não repete chamada: a documentação dele não oferece idempotência, e o
 * timeout não diz se a operação aconteceu.
 */
final class AsaasClient
{
    /**
     * Números com casas decimais fora de texto. O que está entre aspas é pulado.
     */
    private const string DECIMAL_PATTERN = '/"(?:[^"\\\\]++|\\\\.)*+"(*SKIP)(*FAIL)|-?\d+\.\d+/';

    /**
     * @param  array<string, string|int>  $query
     * @return array<string, mixed>|null nulo quando o Asaas não conhece o endereço
     *
     * @throws GatewayException
     */
    public function get(#[SensitiveParameter] string $apiKey, string $path, array $query = []): ?array
    {
        return $this->send($apiKey, 'GET', $path, ['query' => $query]);
    }

    /**
     * O valor vai como número em reais, escrito a partir dos centavos.
     *
     * @param  non-empty-array<string, mixed>  $body
     * @return array<string, mixed>
     *
     * @throws GatewayException
     */
    public function post(#[SensitiveParameter] string $apiKey, string $path, array $body, ?int $valueCents = null): array
    {
        try {
            $json = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            throw new GatewayException('O pedido ao Asaas não pôde ser montado.', wasRefused: true, previous: $exception);
        }

        if (! is_null($valueCents)) {
            $json = '{"value":'.Money::toDecimal($valueCents).','.mb_substr($json, 1);
        }

        return $this->send($apiKey, 'POST', $path, ['body' => $json], $body + ['value_cents' => $valueCents])
            ?? throw new GatewayException("O Asaas não conhece {$path}.", wasRefused: true);
    }

    /**
     * @return array<string, mixed>|null nulo quando o Asaas não conhece o endereço
     *
     * @throws GatewayException
     */
    public function delete(#[SensitiveParameter] string $apiKey, string $path): ?array
    {
        return $this->send($apiKey, 'DELETE', $path);
    }

    /**
     * @param  array<string, mixed>  $options
     * @param  array<string, mixed>  $loggedBody
     * @return array<string, mixed>|null
     *
     * @throws GatewayException
     */
    private function send(#[SensitiveParameter] string $apiKey, string $method, string $path, array $options = [], array $loggedBody = []): ?array
    {
        $headers = ['access_token' => $apiKey, 'User-Agent' => $this->setting('user_agent')];
        $context = ['method' => $method, 'path' => $path, 'headers' => $headers, 'query' => $options['query'] ?? [], 'body' => $loggedBody];

        try {
            $response = $this->request($headers)->send($method, $path, $options);
        } catch (ConnectionException $exception) {
            Log::channel('payments')->error('[ERRO] o Asaas não respondeu', [...$context, 'exception' => $exception]);

            throw new GatewayException('O Asaas não respondeu.', previous: $exception);
        }

        $body = $this->decode($response);
        Log::channel('payments')->info('[INFO] chamada ao Asaas', [...$context, 'status' => $response->status(), 'response' => $body]);

        if ($response->notFound()) {
            return null;
        }

        if ($response->failed() || is_null($body)) {
            $code = $body['errors'][0]['code'] ?? 'sem código';

            throw new GatewayException("O Asaas respondeu {$response->status()} ({$code}).", wasRefused: $response->clientError());
        }

        return $body;
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function request(#[SensitiveParameter] array $headers): PendingRequest
    {
        return Http::baseUrl($this->setting('url'))
            ->withHeaders($headers)
            ->acceptJson()
            ->contentType('application/json')
            ->withoutRedirecting()
            ->connectTimeout(3)
            ->timeout((int) config('rentclause.payment.asaas.timeout_seconds'));
    }

    /**
     * Os valores em reais viram texto antes da leitura, e assim nenhum passa por ponto flutuante.
     *
     * @return array<string, mixed>|null
     */
    private function decode(Response $response): ?array
    {
        $json = preg_replace(self::DECIMAL_PATTERN, '"$0"', $response->body());

        try {
            $body = json_decode((string) $json, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            Log::channel('payments')->error('[ERRO] resposta do Asaas não é JSON', ['exception' => $exception, 'status' => $response->status()]);

            return null;
        }

        return is_array($body) ? $body : null;
    }

    private function setting(string $name): string
    {
        $value = config("rentclause.payment.asaas.{$name}");

        return is_string($value) && $value !== '' ? $value : throw new LogicException('Preencha ASAAS_URL e ASAAS_USER_AGENT no .env.');
    }
}
