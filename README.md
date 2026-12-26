# rentclause

Aluguel residencial do contrato ao recibo, para quem aluga direto. O locador monta o contrato, as duas partes assinam, a cobrança de cada mês nasce sozinha e o recibo sai quando o pagamento entra. Cada lado tem a sua área, no computador ou no celular, pelo navegador.

[English summary](README.en.md)

> **Leia antes de usar com um contrato de verdade**
>
> - **O pagamento é simulado.** Nada é cobrado. O simulador vem junto e roda no seu computador.
> - **O Asaas nunca foi testado com uma conta real.** A integração só foi provada com respostas montadas a partir da documentação dele.
> - **A assinatura é eletrônica simples.** Guarda a conta, o e-mail confirmado, a data, o IP, o aparelho e o hash do texto. Não confere documento de identidade e não usa certificado ICP-Brasil.
> - **O modelo de contrato precisa da revisão de um advogado.**

![Painel do locador: os totais do mês, a folha do contrato e a linha do tempo dos meses](site/media/painel.webp)

## Instalar

Você precisa de:

- PHP 8.4 com as extensões `pdo_sqlite`, `gd`, `exif` e `mbstring`
- [Composer](https://getcomposer.org/download/)
- [Node](https://nodejs.org/) 24

Não precisa instalar banco: os dados ficam num arquivo SQLite.

```sh
git clone https://github.com/edsuuu/rentclause.git
cd rentclause
composer setup
composer serve
```

`composer setup` baixa as dependências, cria o `.env` e o banco, põe os dados de exemplo e monta as telas. Pode rodar de novo sem perder nada. `composer serve` abre o sistema em <http://127.0.0.1:4760> e fica rodando até você apertar Ctrl+C.

## Usar pela primeira vez

Todas as contas de exemplo têm a senha `senha de teste`.

| E-mail | O que ver |
|---|---|
| `locador@example.com` | Locador com um contrato em andamento e um imóvel livre |
| `locatario@example.com` | Conta nova: vira locatário quando aceitar o primeiro convite |
| `moradora@example.com` | Locatária com aluguel a pagar |
| `locadora@example.com` e `inquilino@example.com` | Contrato reajustado, aditivo e acerto final |
| `fiador@example.com` | Fiador com contrato para ler e assinar |
| `administradora@example.com` | Quem ajuda o primeiro locador, com permissão limitada |

O caminho completo, em cinco minutos, com dois navegadores (ou uma janela normal e uma anônima):

1. Entre como `locador@example.com` num deles.
2. Clique em **Novo contrato**, escolha o apartamento livre, escreva `locatario@example.com` e o valor do aluguel. Clique em **Enviar convite**. O nome e o CPF do convidado só aparecem para o locador depois do aceite.
3. O convite vai para o e-mail, que aqui é um arquivo. Pegue o link:

   ```sh
   grep -o 'http[^ ]*/convite/[A-Za-z0-9]*' storage/logs/mail.log | tail -1
   ```

   No outro navegador, entre como `locatario@example.com`, abra o link e clique em **Aceitar convite**.
4. De volta ao locador, abra o rascunho em **Contratos**, clique em **Enviar para assinatura** e assine repetindo a senha.
5. O locatário clica em **Ler e assinar**, confere e assina. O contrato fica ativo e a primeira cobrança nasce.
6. Em **Aluguel**, o locatário abre o simulador de pagamento e paga.
7. Olhe o painel do locador sem recarregar: o mês recebe o carimbo, e o recibo aparece nas duas áreas.

Nenhum e-mail sai do seu computador. Convites e avisos ficam em `storage/logs/mail.log`.

## Ver outro mês

O agendador do Laravel gera as cobranças e manda os avisos. No seu computador, deixe `php artisan schedule:work` rodando em outro terminal, ou chame cada tarefa:

```sh
php artisan clock:fix "2027-03-01 09:00"   # o sistema passa a achar que é este dia
php artisan charges:generate               # gera as cobranças do mês
php artisan notices:send                   # manda os avisos
php artisan clock:fix                      # volta ao dia de verdade
```

Outras tarefas: `leases:deadlines` põe na fila o e-mail que avisa o locador do reajuste, 30 dias antes, e `payments:reconcile` acha pagamento cujo aviso se perdeu. Para ver essa última trabalhar, ponha `FAKE_NOTICES=dropped` no `.env`: o simulador recebe e não avisa.

O fim do prazo não vai por e-mail. Ele aparece no painel do locador, junto do reajuste, também 30 dias antes.

## Conferir um contrato assinado

```sh
php artisan contracts:verify 1
```

Refaz o hash do texto, das assinaturas e do PDF, e acusa o que foi trocado.

## Pôr na internet

O que muda num servidor de verdade (endereço, banco, e-mail, cópia dos arquivos, agendador e o provedor de pagamento) está em [docs/owner-runbook.md](docs/owner-runbook.md). Leia antes: com `PAYMENT_PROVIDER=fake`, qualquer locatário dá o próprio aluguel como pago.

## Dados pessoais

Cada pessoa baixa os próprios dados e apaga a conta em **Conta**. Apagar tira nome, CPF e e-mail. O contrato assinado e os recibos ficam por pelo menos cinco anos, e nada os apaga sozinho depois. Foto e documento só abrem para quem tem permissão, e cada abertura fica registrada.

## Mexer no código

```sh
composer check   # estilo, tipos e testes
composer race    # processos simultâneos contra as regras de unicidade
npm run e2e      # todas as telas em Chromium, Firefox e WebKit, depois de "npx playwright install"
```

- [Como contribuir](CONTRIBUTING.md) e [por onde começar](docs/first-tasks.md)
- [Arquitetura](docs/arquitetura.md), [decisões](docs/decisoes.md) e [API](docs/api.md)
- [O que foi provado, e o que não foi](docs/validacao.md)
- [Avisar de uma falha de segurança](SECURITY.md)

## Licença

[MIT](LICENSE). As partes de outras pessoas estão em [NOTICE](NOTICE).
