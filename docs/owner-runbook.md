# O que só o dono faz

Cada item depende da sua conta ou da sua decisão.

## 1. Cuidar dos minutos do GitHub Actions

Repositório privado gasta minutos do seu plano; público não gasta. Cada envio para `work/web` roda o fluxo `web` inteiro, que soma cerca de 40 minutos. Envie várias mudanças juntas.

Em 26/12/2026 o GitHub chegou a recusar todos os jobs, sem começar nenhum:

> The job was not started because recent account payments have failed or your spending limit needs to be increased.

Horas depois voltou a rodar. Se acontecer de novo, veja **Settings, Billing and plans** da sua conta e rode outra vez:

```sh
gh run list -R edsuuu/rentclause --workflow web.yml --limit 1
gh run rerun <número> -R edsuuu/rentclause
gh run watch <número> -R edsuuu/rentclause -i 30
```

## 2. Refazer o vídeo da página, quando a tela mudar

O job do Chromium grava os dois navegadores fazendo o critério principal. Baixe e junte lado a lado:

```sh
gh run download <número> -R edsuuu/rentclause -n test-results-chromium -D test-results
cd test-results/recording
ffmpeg -sseof -$(ffprobe -v error -show_entries format=duration -of csv=p=0 tenant.webm) -i landlord.webm -i tenant.webm \
  -filter_complex "[0]scale=-2:800,setsar=1,pad=iw+16:ih:0:0:0xb08d3c[a];[1]scale=-2:800,setsar=1[b];[a][b]hstack,fps=25,format=yuv420p" \
  -an -c:v libx264 -crf 25 -preset slow -movflags +faststart ../../site/media/thread.mp4
```

Os dois vídeos terminam juntos, e o do locador começa antes: por isso o corte pelo fim. Assista inteiro antes de publicar.

## 3. Tornar o repositório público

O histórico foi conferido: sem chave, sem e-mail pessoal e sem caminho do seu computador. Antes de mudar a visibilidade:

1. Repita a conferência, porque pode ter entrado commit depois:

   ```sh
   git log --all -p | grep -cE '/(Users|home)/[a-z]'
   git log --all --format='%an <%ae>' | sort -u
   ```

2. Decida sobre `docs/plano.md`, `docs/objetivo.md` e `docs/decisoes.md`. Eles citam `../programa/`, uma pasta do seu computador que ninguém mais tem. Não há segredo nisso, mas confunde quem lê.
3. Junte `work/web` na `main`, que é o que as pessoas vão ver e clonar.
4. Mude em **Settings, General, Change repository visibility**.
5. Ligue **Settings, Advanced Security, Private vulnerability reporting**. `SECURITY.md` conta com isso.

## 4. Publicar a página

`.github/workflows/pages.yml` está pronto e nunca rodou. Ele só roda se você mandar.

1. Em **Settings, Pages, Source**, escolha **GitHub Actions**.
2. Rode, com o arquivo já na `main`:

   ```sh
   gh workflow run pages.yml -R edsuuu/rentclause
   ```

## 5. Testar o Asaas de verdade

A integração nunca falou com o Asaas. Comece pelo ambiente de testes dele, que não movimenta dinheiro.

1. Crie uma conta em <https://sandbox.asaas.com> e gere a chave da API.
2. No `.env`: `PAYMENT_PROVIDER=asaas`, `ASAAS_URL=https://api-sandbox.asaas.com/v3` e `ASAAS_USER_AGENT=rentclause`.
3. No sistema, como locador, em **Cobranças, Conta de recebimento**, cole a chave. Ela fica cifrada no banco. Não a escreva no `.env`, numa issue nem num commit.
4. O aviso de pagamento precisa de um endereço que o Asaas alcance. No seu computador ele não chega: use `php artisan payments:reconcile`.
5. Confira estes casos, e anote o resultado em [validacao.md](validacao.md): Pix pago, boleto pago, duas aberturas da mesma cobrança, parte do valor, baixa manual com o Pix ainda aberto, e devolução.

## 6. Pôr num servidor

| Ajuste | Por quê |
|---|---|
| `APP_ENV=production` e `APP_DEBUG=false` | Desliga o relógio de teste e a página de erro com detalhes |
| `APP_URL` com o endereço de verdade, em `https` | Pedido com outro endereço é recusado, e os links dos e-mails saem dele |
| `TRUSTED_PROXIES` com o IP do proxy, se houver um | Sem isso, a assinatura grava o IP do proxy, e o limite de tentativas vale para todo mundo junto |
| `PAYMENT_PROVIDER=asaas` | Com `fake`, qualquer locatário dá o aluguel como pago |
| PostgreSQL 18 ou MySQL 8.4 | O SQLite é para o seu computador |
| `MAIL_MAILER=smtp` e os dados do seu servidor de e-mail | Com `log`, convite e aviso não saem |
| Servidor web apontando para `public/` | `composer serve` é só para desenvolver |

Instale com `composer install --no-dev`, `npm ci`, `npm run build`, `php artisan key:generate` e `php artisan migrate --force`. **Não rode `composer setup` nem `db:seed`**: eles criam contas com senha pública.

O agendador precisa de uma linha no cron:

```cron
* * * * * cd /caminho/do/rentclause && php artisan schedule:run >> /dev/null 2>&1
```

Faça cópia do banco, da pasta de documentos (`DOCUMENTS_PATH`) e da `APP_KEY`. Sem a `APP_KEY`, a chave do Asaas de cada locador não abre mais. De tempos em tempos, volte a cópia em outro lugar e rode `php artisan contracts:verify`.

## 7. Mostrar a um advogado

- O modelo de contrato, em `resources/views/contracts/`.
- O aviso de privacidade, em `/privacidade`, e o prazo de guarda de cinco anos.
- A cláusula que faz as partes aceitarem a assinatura eletrônica simples.
