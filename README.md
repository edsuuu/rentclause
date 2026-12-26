# rentclause

Aluguel do contrato ao recibo, para quem aluga direto: o locador cria o contrato, as duas partes assinam, a cobrança do mês nasce sozinha e o recibo sai quando o pagamento entra.

Em construção. Hoje funciona o caminho principal, com imóveis e fotos, convite do locatário por e-mail e pagamento simulado, e a vida do contrato: fiador, aditivo, reajuste, pedido de saída, encerramento e acerto. O locador dá baixa, recebe em partes, estorna e cancela; as duas partes fazem a vistoria e conversam nos chamados; e um administrador ajuda com permissão limitada. Nada é cobrado de verdade.

## Rodar

Precisa de PHP 8.4 com SQLite, GD e EXIF, Composer e Node 24.

```sh
composer setup
composer serve
```

Entre em `http://127.0.0.1:4760` com `locador@example.com` ou `locatario@example.com`. Para ver contratos reajustados, encerrados e com fiador, entre com `locadora@example.com`, `inquilino@example.com` ou `fiador@example.com`. `administradora@example.com` cuida dos chamados e contratos do primeiro locador. A senha de todos está em `database/seeders/UserSeeder.php`. Os e-mails não saem: ficam em `storage/logs/mail.log`.

A cobrança de cada mês sai do agendador do Laravel (`php artisan schedule:work`) ou de `php artisan charges:generate`. Para ver outro mês, `php artisan clock:fix "2027-03-01 09:00"`; sem a data, volta ao relógio de verdade.

O agendador também manda os e-mails (`php artisan notices:send`) e relê no provedor o que ficou pela metade (`php artisan payments:reconcile`). Para ver a conciliação trabalhar, ponha `FAKE_NOTICES=dropped` no `.env`: o simulador paga e não avisa.

## Receber de verdade

`PAYMENT_PROVIDER=asaas` liga Pix e boleto pelo Asaas, na conta de cada locador. O locador liga a conta em Cobranças, Conta de recebimento: a chave fica cifrada, e o dinheiro vai direto para ele. **Isso ainda não foi testado com uma conta real.** O que foi conferido está em `docs/decisions/E2.md`.

O agendador avisa ainda do reajuste, 30 dias antes, e do fim do prazo (`php artisan leases:deadlines`).

## Conferir um contrato

```sh
php artisan contracts:verify 1
```

Refaz o hash do texto, das assinaturas e do PDF guardado de cada versão, e acusa o que foi trocado. O artigo de lei de cada regra está em `docs/decisions/E3.md`.

## Conferir

```sh
composer check          # estilo, tipos e testes
composer race           # processos simultâneos contra as chaves únicas
npm run e2e             # caminho principal e todas as telas em Chromium, Firefox e WebKit
npm run shots -- landlord tenant billing   # fotos das telas em test-results/shots
```

Os navegadores vêm de `npx playwright install`. Os dois últimos rodam no GitHub Actions a cada envio de `work/web`, que guarda as fotos por três dias.

## Dados pessoais

Cada pessoa baixa os próprios dados e apaga a conta em Conta. Apagar tira nome, CPF e e-mail; o contrato assinado e os recibos ficam por pelo menos cinco anos (`privacy.retention_years` em `config/rentclause.php`), e nada os apaga sozinho depois. Mudou o texto de `/privacidade`? Troque `privacy.text_version` para pedir outro aceite. Foto e documento só saem por rota com permissão, e cada abertura fica registrada.

## O que a assinatura é, e o que não é

É uma assinatura eletrônica simples: guarda a conta, o e-mail confirmado, a data, o endereço IP, o aparelho e o hash do texto. Ela não confere documento de identidade e não usa certificado ICP-Brasil. O modelo de contrato precisa de revisão de um advogado antes do uso.
