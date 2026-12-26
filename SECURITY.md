# Segurança

## Como avisar de uma falha

Não abra issue pública. Use **Security, Report a vulnerability** na página do repositório no GitHub: só quem mantém o projeto lê.

Conte o que você fez, o que aconteceu e o que esperava. Use só dados fictícios, como `pessoa@example.com`, e nunca um CPF, um contrato ou uma chave de verdade.

O projeto é mantido no tempo livre e não promete prazo de resposta. A correção sai na branch principal; não há versões antigas com suporte.

## O que mais interessa

- Ver ou mudar contrato, cobrança, recibo, foto ou documento de outra pessoa.
- Assinar por outra pessoa, ou ler o link de um convite que não é seu.
- Descobrir o nome ou o CPF de quem ainda não aceitou o seu convite, ou se um e-mail convidado já tem conta.
- Dar baixa sem pagamento, ou mudar o valor de uma cobrança.
- Achar CPF, e-mail inteiro, senha, token ou chave no log ou numa resposta.

## O que já se sabe

- A assinatura é eletrônica simples. Ela prova o controle do e-mail e da conta, e não confere documento de identidade.
- As senhas de exemplo são públicas. Não rode `db:seed` numa instalação aberta à internet.
- O simulador de pagamento e o relógio de teste são para o seu computador. O que conferir antes de publicar uma instalação está em [docs/owner-runbook.md](docs/owner-runbook.md).
