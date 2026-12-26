# Como contribuir

Procura por onde começar? Veja [docs/first-tasks.md](docs/first-tasks.md).

## Preparar

Instale como no [README](README.md). Antes de mudar uma regra, leia:

- [docs/arquitetura.md](docs/arquitetura.md): onde cada coisa mora.
- [docs/decisoes.md](docs/decisoes.md) e [docs/decisions/](docs/decisions): o que já foi decidido, e por quê.
- [docs/objetivo.md](docs/objetivo.md): os critérios de aceite, e o que fica fora de propósito.

## Regras do código

- Código, classe e coluna em inglês. Texto de tela, comentário e documento em português.
- Dinheiro é inteiro, em centavos, em coluna terminada em `_cents`.
- "Hoje" vem de `App\Support\BusinessClock`, nunca de `now()` numa regra de vencimento.
- Contrato, cobrança e pagamento só mudam em `app/Services`. O valor nunca vem do navegador.
- Regra que vem da lei cita o artigo no código e na mensagem.
- Migration nova só acrescenta. As que existem não mudam.
- Nenhuma dependência nova sem conversar antes numa issue.
- Só dados fictícios: nomes inventados e e-mails `@example.com`.

## Testar

```sh
composer check   # estilo, tipos e testes
composer race    # processos simultâneos
```

Mudou uma tela? O teste de navegador roda no GitHub Actions. Se quiser rodar no seu computador:

```sh
npx playwright install chromium
npm run e2e -- --project=chromium
```

Tela nova entra num arquivo de `tests/e2e/media/groups/`, e com isso passa pela matriz de larguras, temas, teclado e contraste.

## Enviar

Um assunto por pull request, com o teste que falhava antes. A mensagem do commit é uma linha em português, com o tipo na frente: `fix: recibo com dois itens de mesmo nome`.

A sua contribuição sai com a mesma licença do projeto, a [MIT](LICENSE).
