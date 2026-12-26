<?php

declare(strict_types=1);

namespace App\Logging;

use Monolog\Formatter\LineFormatter;

/**
 * Tira do log o que identifica a pessoa ou dá acesso à conta: campos conhecidos pelo nome, e e-mail,
 * CPF e credencial em qualquer texto, inclusive em mensagem de exceção.
 */
final class MaskedFormatter extends LineFormatter
{
    private const string MASK = '***';

    private const array SECRET_KEYS = [
        'authorization', 'token', 'access_token', 'asaas-access-token', 'api_key', 'password',
        'name', 'email', 'cpf', 'cpfcnpj', 'pix_code', 'payload', 'encodedimage',
    ];

    private const array SECRET_PATTERNS = [
        '/\$aact_[^\s"\']+/',
        '/Bearer\s+[^\s"\']+/i',
        '#/(?:convite|nova-senha)/[^\s"\']+#',
        '/\b\d+\|[A-Za-z0-9]{40,}/',
        '/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/',
        '/(?<!\d)\d{3}\.?\d{3}\.?\d{3}-?\d{2}(?!\d)/',
    ];

    public function __construct()
    {
        parent::__construct(dateFormat: 'Y-m-d H:i:s', allowInlineLineBreaks: true, ignoreEmptyContextAndExtra: true);
    }

    protected function normalize(mixed $data, int $depth = 0): mixed
    {
        if (is_array($data)) {
            foreach (array_keys($data) as $key) {
                if (in_array(mb_strtolower((string) $key), self::SECRET_KEYS, true) && ! is_array($data[$key])) {
                    $data[$key] = self::MASK;
                }
            }
        }

        $normalized = parent::normalize($data, $depth);

        return is_string($normalized) ? (string) preg_replace(self::SECRET_PATTERNS, self::MASK, $normalized) : $normalized;
    }
}
