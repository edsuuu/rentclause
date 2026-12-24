# rentclause: arquitetura

O pedido do dono (`../programa/pedidos/rentclause.md`) vale mais que este documento. Os critérios numerados estão em `docs/objetivo.md`; o que cada tarefa entrega, em `docs/plano.md`.

## Visão geral

Dois programas no mesmo repositório, com uma fronteira só entre eles: a API.

```
navegador do locador ─┐                         ┌─ provedor de pagamento (simulado ou Asaas)
navegador do locatário┼─ Livewire ─┐            │        ▲ cria cobrança      │ aviso assinado
                      │            ▼            │        │                    ▼
aplicativo (mobile/) ─┴─ /api/v1 ─► app/Services ─► app/Gateways      WebhookController
                                       │   ▲                                  │
                                       ▼   └──────── PaymentSync ◄────────────┘
                                  app/Domain (PHP puro)        (relê o pagamento no provedor)
                                       │
                                  banco + disco privado
```

- **Servidor** (raiz do repositório): Laravel com Livewire. Entrega as duas áreas da web, a API `/api/v1`, o recebimento de avisos de pagamento e os comandos agendados. Todas as regras moram aqui.
- **Aplicativo** (`mobile/`): outro projeto Laravel, com NativePHP Mobile. O PHP roda dentro do aparelho e desenha telas em SwiftUI e Compose. É um cliente fino: não calcula dinheiro, não decide permissão e não guarda regra de contrato. Só fala com `/api/v1`.

## Módulos do servidor

| Pasta | O que tem | Depende de |
|---|---|---|
| `app/Domain` | PHP puro, sem Laravel, sem banco, sem relógio: `Money`, `Competence`, `BusinessDays`, `DueDate`, `LateFees`, `Proration`, `PaymentAllocation`, `LeaseRules`, `ExitFine`, `Adjustment`, `Settlement`, `ContentHash`, `BrCode` | nada |
| `app/Support/BusinessClock.php` | "Hoje" e "agora" em `America/Sao_Paulo`. Único lugar que lê o relógio para regra de contrato e de dinheiro. Em ambiente local e de teste aceita data fixada | Laravel |
| `app/Services` | Um caso de uso por classe (`Leases/SignVersion`, `Billing/PaymentSync`...). **Único lugar que altera contrato, cobrança, pagamento e recibo.** Abre a transação, chama o domínio, grava | Domain, modelos, Gateways |
| `app/Gateways` | Fronteiras externas com duas implementações reais cada: `PaymentGateway` (`FakeGateway`, `Asaas/AsaasGateway`) e `Push/PushSender` (`LogPushSender`, `FcmPushSender`) | HTTP |
| `app/Livewire`, `app/Http/Api/V1`, `app/Http/Controllers` | Bordas. Validam a entrada, chamam um serviço, devolvem tela ou JSON. Um teste de arquitetura reprova borda que grave contrato, cobrança ou pagamento | Services, Policies |
| `app/Policies` | Quem pode ver e fazer o quê. A mesma política serve a web e a API | modelos |
| `app/Console` | Geração mensal, régua de avisos, conciliação, prazos de contrato, `contracts:verify` | Services |

Sem repositório, DTO por tabela ou barramento de eventos: os modelos Eloquent são usados direto pelos serviços. Interface só nas duas fronteiras acima.

## Dados

Dinheiro é sempre `integer` em coluna `_cents`. As restrições abaixo são a garantia de não duplicar; o código só as respeita.

| Tabela | Para quê | Restrição que importa |
|---|---|---|
| `users` | Uma conta por pessoa, com CPF. Papel não é coluna: vem de ser dono de imóvel, parte de contrato, fiador ou administrador | e-mail e CPF únicos |
| `properties`, `property_photos`, `property_managers` | Imóvel, fotos e administrador com as três permissões | |
| `invitations` | Convite do locatário e do fiador, enviado só ao e-mail do convidado: hash do token, e-mail, validade, uso | token único, `used_at`; o link nunca volta para quem convidou |
| `leases` | O contrato: partes, imóvel, estado, **uma coluna `guarantee_type`** (com o valor `none`), `billing_mode` (`postpaid` ou `prepaid`), dia do vencimento e o encerramento (`keys_returned_on`, motivo, autor) | uma garantia por desenho; `prepaid` só sem garantia |
| `lease_versions` | Conteúdo travado (JSON canônico), SHA-256, PDF e hash do PDF. Aditivo é uma versão nova. Estado: rascunho, aguardando assinatura, assinada, cancelada ou recusada, com motivo | `(lease_id, number)` única; sem `UPDATE` do conteúdo depois de travada |
| `lease_terms` | Valor e itens vigentes a partir de uma data (reajuste e aditivo criam linha nova) | `(lease_id, starts_on)` única |
| `signatures` | Quem assinou qual versão: nome, CPF, e-mail e a data em que foi confirmado, IP, agente, UTC e hash assinado | `(lease_version_id, user_id)` única |
| `charges`, `charge_items` | Cobrança por competência; aluguel, condomínio, IPTU e desconto em linhas | `(lease_id, competence)` única |
| `payment_requests` | Emissão no provedor: cobrança, provedor, `external_reference` gerada aqui, `provider_payment_id`, valor, validade, estado (reservada, ativa, paga, cancelada, vencida), Pix e boleto devolvidos, tentativas | `open_charge_id` única: vale o `charge_id` enquanto a emissão está reservada ou ativa e `NULL` depois, o que dá no máximo uma emissão ativa por cobrança em SQLite, PostgreSQL e MySQL; `external_reference` única |
| `payments` | Baixa: do provedor (ligada à emissão) ou manual com motivo e autor. `excess_cents` guarda o que entrou além do devido | `(provider, provider_payment_id)` única |
| `payment_events` | Cada aviso recebido | `event_key` única, `processed_at` |
| `refunds` | Estorno total ou parcial | soma limitada ao pago por `UPDATE` condicional |
| `receipts`, `receipt_counters` | Recibo numerado por locador | `payment_id` única; `(landlord_id, number)` única |
| `notices` | Caixa de saída dos e-mails | `dedupe_key` única, em texto (`payment:{id}:received`, `charge:{id}:due-5`, `lease:{id}:adjustment:{ano}`), `sent_at` |
| `payment_accounts` | Chave do provedor de cada locador, cifrada | uma por locador |
| `inspections`, `inspection_rooms`, `inspection_photos` | Vistoria de entrada e de saída | `client_uuid` única por foto |
| `maintenance_requests`, `maintenance_messages` | Chamado e conversa | |
| `exit_requests`, `settlements` | Pedido de saída do locatário; acerto final com a resposta do locatário (sem resposta, aceito, contestado) | um acerto por contrato |
| `documents`, `document_accesses` | Arquivo no disco privado e quem abriu | |
| `devices` + tokens do Sanctum | Aparelho, token e registro de notificação | token com hash, revogável |
| `consents`, `audit_log` | Consentimento com a versão do texto; ações sensíveis | |

Nenhuma tabela guarda saldo de ninguém.

## Fluxos

**Contrato.** `DraftLease` monta o conteúdo pelo modelo e passa por `LeaseRules`, que recusa cláusula contrária à lei citando o artigo. `LockVersion` gera o JSON canônico, calcula o SHA-256 e trava. Enquanto faltar assinatura, `CancelVersion` (locador) e `DeclineVersion` (locatário ou fiador, com motivo) encerram a versão, que fica guardada e não aceita mais assinatura. `SignVersion` recusa conta sem e-mail confirmado, confere a senha de quem assina e grava a trilha, a data da confirmação do e-mail e o hash assinado. Os signatários exigidos saem do conteúdo travado: locador, locatário, fiador e, quando o locador pedir, o cônjuge do fiador (decisão 6). Com todas as assinaturas, `ActivateLease` gera o PDF uma vez, grava no disco privado com o hash do arquivo e chama `GenerateCharges` para a primeira competência. `LockVersion` e `ActivateLease` recusam quando o imóvel já tem outro contrato aguardando assinatura ou ativo em período que se cruza. `ponytail:` conferido no serviço, sem restrição no banco, porque período não cabe em chave única; dois envios no mesmo instante podem passar, e a ativação confere de novo dentro da transação.

**Cobrança do mês.** O agendador chama `GenerateCharges` todo dia. Para cada contrato ativo e cada competência devida, insere a cobrança; a restrição única faz a segunda tentativa não inserir nada. O valor vem do `lease_terms` vigente na data mais tardia entre o primeiro dia da competência e o início do contrato: contrato que começa em 15/01 usa a linha de 15/01 e cobra janeiro proporcional. O vencimento sai de `DueDate` com o `billing_mode` do contrato (decisão 14). Contrato encerrado não entra, e nenhuma competência depois de `keys_returned_on` é gerada.

**Pagamento.** O locatário abre a cobrança; `StartPayment` devolve a emissão ativa ou reserva uma linha em `payment_requests` e só então pede Pix e boleto ao `PaymentGateway`, com o valor do dia calculado por `AmountDue` (decisão 15). O provedor avisa o `WebhookController`, que confere a assinatura, grava o `payment_event` e chama `PaymentSync`. O `PaymentSync` **relê o pagamento no provedor**, grava a baixa (inserção protegida pela chave única), fecha a emissão, reparte o valor com `PaymentAllocation` pelo devido na data do pagamento lida do provedor, guarda em `excess_cents` o que passar, emite o recibo com o próximo número do locador e põe o aviso na caixa de saída. Só então marca `processed_at`. `payments:reconcile` faz o mesmo caminho para aviso que nunca chegou.

**Encerramento.** `EndLease`, chamado pelo locador ou pelo administrador de contratos, grava a data da entrega das chaves, o motivo e o autor; o pedido de saída do locatário termina no mesmo serviço. Na mesma transação: o contrato fica encerrado, as cobranças de competências posteriores e as emissões delas são canceladas, a régua para, o locatário é avisado e o acerto é aberto. O acerto não segura o encerramento (decisão 16).

**Tela do locador.** O painel usa `wire:poll` de 5 s e redesenha a linha do tempo quando a baixa aparece.

**Aplicativo.** Entra com e-mail e senha em `POST /api/v1/auth/token`, recebe um token do aparelho, cifra com `Crypt` e guarda no SQLite do aparelho. Cada tela chama o `RentclauseClient`; a resposta vai para o `ResponseCache` com a data. Foto de vistoria vira um job na fila `database` do aparelho, com um `client_uuid` gerado no momento da foto.

## API `/api/v1`

- JSON. Dinheiro em inteiros `_cents`, datas `YYYY-MM-DD`, instantes em UTC ISO-8601, erros no formato de validação do Laravel.
- Mudança compatível entra na v1; mudança que quebra cria a v2. `docs/api.md` descreve, e `docs/api/examples/*.json` são conferidos pelos testes do servidor e usados como resposta nos testes do aplicativo.
- Token do Sanctum por aparelho, com nome e plataforma, validade de 90 dias, hash no banco. `GET /devices` lista, `DELETE /devices/{id}` revoga, na web e no aplicativo. Revogado responde 401.
- Limite: 5 tentativas de entrada por minuto por e-mail e IP; 60 chamadas por minuto por token.
- Recursos: `auth/token`, `me`, `devices`, `tenant/next-charge`, `charges`, `charges/{id}/payment`, `receipts` e `receipts/{id}/pdf`, `leases`, `leases/{id}/pdf`, `leases/{id}/versions/{n}/signatures`, `leases/{id}/versions/{n}/decline`, `leases/{id}/termination`, `landlord/month`, `properties`, `maintenance-requests` e mensagens, `inspections` com `PUT .../photos/{client_uuid}`, `leases/{id}/exit-requests`, `devices/current/push-token`.
- Envio de foto é `PUT` com o `client_uuid` na rota: repetir o envio devolve a mesma foto.
- `POST charges/{id}/payment` repetido devolve a mesma emissão ativa. Enquanto ela está sendo criada, responde 202 e o cliente consulta de novo.

## Decisões

Cada uma com as opções, a escolha e o motivo. As caras de desfazer vêm primeiro.

### 1. Aplicativo: NativePHP Mobile 4, não Flutter

Critérios do dono, nesta ordem: resultado nativo nos dois, um código só, testes automáticos, menos linguagens.

| | NativePHP Mobile 4.10.2 + `mobile-ui` 0.12.2 | Flutter 3.50.4 (Dart 3.14) |
|---|---|---|
| Resultado nativo | Telas são SwiftUI e Compose de verdade: barra, abas, folha, lista, letra grande e leitor de tela são os do sistema | Desenha os próprios componentes, parecidos com os do sistema; acessibilidade e área segura boas, mas não são os controles do sistema |
| Um código só | Sim | Sim |
| Testes automáticos | `Native::test` roda neste Mac, em PHP, sem SDK (dois protótipos em `docs/prototype/`, 1,5 s e 0,09 s). Aparelho só no CI | `flutter test` é excelente, mas exige o SDK do Flutter, que não pode ser instalado neste Mac. Nada rodaria antes do CI |
| Linguagens | PHP, a mesma do servidor. Swift e Kotlin só no plugin de biometria | Dart em todo o aplicativo |
| Maturidade | Versão 4 tem meses; `mobile-ui` está em 0.x | Anos de produção |
| Recursos de celular | Câmera, compartilhar, rede, arquivo, diálogo: MIT no Packagist. Cofre, biometria e notificação oficiais são pagos (decisão 2) | Todos gratuitos e mantidos pelo Flutter |

**Escolha:** NativePHP. Ganha nos critérios 1, 3 e 4, empata no 2. Perde em maturidade e nos três plugins pagos.

**Saída se der errado:** o aplicativo é fino e a API é o contrato. Trocar por Flutter refaz só `mobile/`; servidor, API e exemplos ficam. O sinal para trocar: o CI não conseguir compilar e rodar o caminho principal nos dois sistemas depois de uma tarefa inteira de correção.

React Native e Kotlin Multiplatform foram descartados sem protótipo: trazem outra linguagem e exigem SDK para testar, como o Flutter, sem a vantagem dele em maturidade de componentes.

### 2. Cofre, biometria e notificação sem plugin pago

Conferido em 24/12/2026: `nativephp/mobile-secure-storage`, `nativephp/mobile-biometrics` e `nativephp/mobile-firebase` não estão no Packagist. Ficam em `plugins.nativephp.com`, licença `proprietary`, com chave de compra. Repositório público em MIT não pode depender deles, e criar conta ou comprar é do dono.

- **Token.** O núcleo (MIT) gera uma `APP_KEY` por aparelho e a guarda no Keychain (iOS) e no Keystore (Android); `Crypt` usa essa chave. O token do aparelho fica cifrado com ela no SQLite do aplicativo. É o que a documentação do NativePHP indica para token de API. Dito com precisão: o que está no cofre do sistema é a chave; o token está cifrado por ela. Quem copia os arquivos do aplicativo não lê o token. Valor que a chave não decifra (aparelho novo, restauração) manda entrar de novo.
- **Biometria.** Plugin próprio em `mobile/plugins/biometrics`, com um arquivo Swift (`LocalAuthentication`) e um Kotlin (`BiometricPrompt`), que implementa `Biometric.Prompt` e dispara o evento `Completed` do núcleo. A tela usa a fachada `Biometrics` do núcleo, então trocar pelo plugin oficial é mudar o `composer.json`. Sem biometria cadastrada, vale a senha do aparelho; sem nenhuma, a senha da conta. Alternativas descartadas: plugins de terceiros no Packagist com 5 a 170 instalações, para guardar a porta de entrada do aplicativo.
- **Notificação.** A fachada `PushNotifications` do núcleo, atrás de verificação de capacidade: sem plugin, o aplicativo funciona e não pede permissão. O lado nativo vem de `fatlum/nativephp-push` 0.1.4 (MIT), adotado só depois de a T7 ler o Swift e o Kotlin dele e registrar. Se reprovar, a v1 sai sem o lado nativo e o guia do dono aponta o plugin oficial. Em qualquer caso, credenciais do Firebase são do dono e a notificação em aparelho fica como não provada.
- **Exceção à regra de uma linguagem:** Swift e Kotlin só em `mobile/plugins/biometrics/resources/`. TypeScript só no Playwright.

`native:plugin:validate` não acusou classe Kotlin com nome diferente do manifesto (protótipo). Um teste em `mobile/tests` compara o manifesto com os dois arquivos nativos.

### 3. Não duplicar: restrição única e `UPDATE` condicional

Opções: trava de linha (`lockForUpdate`), trava de aplicação, restrição no banco. O SQLite não tem trava de linha, então o teste local passaria sem provar nada. Escolha: chave única para inserções (cobrança, emissão, baixa, evento, recibo, foto) e `UPDATE ... WHERE` com contagem de linhas afetadas para contadores e limites (número do recibo, total estornado). Vale igual em SQLite, PostgreSQL e MySQL. Cada garantia tem teste com processos de verdade e contraprova: sem a restrição, o teste falha.

### 4. O aviso de pagamento nunca é a fonte

Opções: confiar no corpo do aviso ou reler no provedor. O Asaas não assina o corpo com HMAC, só manda um token no cabeçalho. Escolha: o aviso só diz "olhe este pagamento"; o valor, o estado e a data vêm da releitura. Repetido, atrasado ou fora de ordem levam ao mesmo estado. O evento só ganha `processed_at` depois de a baixa estar gravada: se a releitura falha, a resposta é 5xx e o reenvio conclui. O simulado assina com HMAC e carimbo de tempo para o teste de assinatura errada e vencida existir.

### 5. Contrato travado por hash, PDF gravado uma vez

Opções: gerar o PDF a cada pedido ou guardar. PDF gerado de novo muda de bytes entre versões da biblioteca, e o hash deixaria de bater. Escolha: o hash que as partes assinam é o do JSON canônico da versão (chaves ordenadas, UTF-8, sem espaço); o PDF é gerado uma vez na ativação, gravado com o próprio SHA-256 e nunca refeito. `contracts:verify` confere os três: conteúdo, assinaturas e arquivo. PDF com `dompdf` (PHP puro, LGPL, citado no `NOTICE`), e não Chrome no servidor.

### 6. Assinatura eletrônica simples, feita aqui

Opções: integrar provedor de assinatura, exigir ICP-Brasil, ou registrar o aceite aqui. O pedido define a terceira. Quem assina está autenticado, repete a senha e marca o aceite; ficam nome, CPF, e-mail, IP, agente, data e hora e o hash assinado. O modelo traz a cláusula em que as partes admitem essa forma (MP 2.200-2/2001, art. 10, § 2º). A tela e o README dizem o que ela é e o que não é.

**Quem assina é quem recebeu o e-mail.** Sem isso, o locador copiaria o link do convite, criaria a conta com os dados do inquilino e assinaria por ele. Então: o convite só sai por e-mail e o link nunca volta para o locador, em tela ou resposta; abrir o link prova que a pessoa lê aquela caixa e confirma o e-mail da conta; `SignVersion` recusa conta sem `email_verified_at` (verificação do Fortify) e grava essa data na trilha. Opção descartada: código por e-mail a cada assinatura, que repete a mesma prova. O que sobra, dito na tela e no README: o e-mail do convidado é digitado pelo locador, e nada aqui confere documento de identidade.

**Fiador casado.** Fiança sem autorização do cônjuge é anulável, salvo na separação absoluta de bens (Código Civil, arts. 1.647, III, e 1.649). O contrato guarda o estado civil e o regime que o fiador declara. Fora da separação absoluta, o locador escolhe: convidar o cônjuge, que entra como mais um signatário, ou seguir, e o contrato sai com a cláusula que registra a falta da autorização. O sistema não confere certidão.

### 7. Atualização da tela: consulta periódica

Opções: WebSocket (Reverb) ou `wire:poll`. O critério é a baixa aparecer em até 10 s sem recarregar. `wire:poll` de 5 s cumpre sem processo extra para quem instala. Troca-se por WebSocket quando houver conversa em tempo real, que está fora da v1.

### 8. Provedor real: Asaas, com a conta de cada locador

Opções: Asaas, Mercado Pago, Pagar.me, Efí. Escolha do Asaas: Pix e boleto na mesma cobrança, ambiente de teste aberto, referência externa para ligar ao nosso identificador e para achar a cobrança depois de um timeout. Cada locador põe a chave da própria conta, cifrada no banco: o dinheiro vai do locatário para a conta do locador e o sistema nunca o segura. Sem subconta nem divisão de pagamento, que ficam com o repasse de imobiliária, fora da v1. Multa e juros são calculados só aqui: a emissão vai ao Asaas no valor do dia, sem `fine` nem `interest` (decisão 15). Valem o valor pago e a data do pagamento lidos de lá; diferença aparece como parcial ou excedente a devolver.

### 9. Régua de avisos como caixa de saída

Opções: disparar e-mail dentro da baixa, fila com trabalhador, ou tabela `notices` enviada pelo agendador. Escolha: tabela. E-mail fora do ar não desfaz baixa, e quem instala não precisa manter trabalhador de fila. Cada aviso sai uma vez pela `dedupe_key`, um texto montado por quem enfileira: `payment:{id}:received`, `charge:{id}:due-5`, `lease:{id}:adjustment:{ano}`. A chave `(charge_id, kind)` engoliria o aviso do segundo pagamento parcial e não serve a aviso sem cobrança, como o do reajuste.

### 10. Papéis por relação, 404 para o que não é seu

Não há coluna de papel. Locador é quem tem imóvel; locatário e fiador são partes de um contrato; administrador tem linha em `property_managers`. Toda consulta parte da pessoa autenticada, e a política devolve 404, não 403, para não confirmar que o documento existe. A matriz de acesso lista cada rota contra cada tipo de pessoa; rota fora da matriz reprova o teste.

### 11. Sem internet no aplicativo: cache de respostas e fila do Laravel

Opções: banco local sincronizado ou cache de leitura com fila de envio. Sincronizar contrato e dinheiro nos dois sentidos traria conflito de regra para o aparelho. Escolha: leitura mostra a última resposta guardada, com a data; a única escrita sem internet é a foto de vistoria, como job na fila `database` que o NativePHP já roda no aparelho. O job reenvia até dar certo; o servidor deduplica pelo `client_uuid`; a foto local só é apagada depois da confirmação.

### 12. Compilação do aplicativo no GitHub Actions

Opções: Bifrost (serviço pago do NativePHP), máquina do dono, GitHub Actions. O pedido define o CI: Android em Linux, iOS em macOS. Os fluxos rodam por `workflow_dispatch` e em mudança de `mobile/**`, com cancelamento do anterior, porque macOS em repositório privado gasta mais minutos. Nada disso roda antes de o dono publicar. Por isso os dois fluxos nascem no começo da T6, com um aplicativo mínimo: se não compilar, descobre-se antes das telas, e não depois delas.

### 13. Bancos

SQLite no desenvolvimento, com WAL, `busy_timeout` e transação `IMMEDIATE`. PostgreSQL 18 e MySQL 8.4 no CI. Neste Mac não há servidor de banco: a corrida em PostgreSQL usa o binário do pacote `@embedded-postgres/darwin-arm64` 18.7.0-beta.19, travado em `tools/pg/`, iniciado por script PHP.

### 14. Vencimento no mês seguinte; no próprio mês, só sem garantia

Opções: vencer no próprio mês da competência, vencer no mês seguinte, ou deixar livre. Vencer no próprio mês é a leitura natural e é cobrança antecipada: a lei proíbe (art. 20) e trata como contravenção (art. 43, III), salvo sem garantia (art. 42). Escolha: `leases.billing_mode`, decidido antes da T1 porque muda `DueDate` e toda cobrança.

- `postpaid`, o padrão e o único aceito com garantia: a competência M vence no dia combinado de M+1.
- `prepaid`, só com `guarantee_type = none`: vence em M, na data mais tardia entre o dia combinado e o sexto dia útil de M.

`LeaseRules` recusa `prepaid` com garantia, citando os artigos. `BusinessDays` conta de segunda a sexta, menos os feriados que recebe por parâmetro; a lista dos nacionais fica em `config/rentclause.php`. `ponytail:` feriado estadual e municipal não entra sozinho; onde houver um nos primeiros dias do mês, a data pode sair um dia antes do sexto dia útil local. Quem instala acrescenta os locais na mesma lista.

A cobrança nasce no primeiro dia da competência, ou na ativação, e aparece na linha do tempo com o vencimento do modo. O locatário pode pagar antes; o que a lei proíbe é exigir.

### 15. Uma emissão ativa por cobrança, no valor do dia

Opções: pedir Pix e boleto ao provedor a cada abertura da cobrança, guardar a emissão dentro de `charges`, ou tabela própria. A primeira cria dois Pix válidos quando o locatário abre em dois aparelhos ou tenta de novo depois de um timeout, e a chave de `payments` aceitaria as duas baixas. Escolha: `payment_requests`.

`StartPayment`:

1. Devolve a emissão ativa, se ela ainda vale.
2. Senão, insere a linha `reserved` com uma `external_reference` nova. A chave única `open_charge_id` faz os concorrentes perderem; quem perde responde "gerando" e a tela consulta de novo.
3. Só quem inseriu chama o provedor. A resposta vira `active`, com identificador, valor, validade e códigos.
4. Timeout ou erro sem resposta deixa a linha `reserved`. A chamada seguinte assume a linha por `UPDATE` condicional (reserva com mais de 30 s), consulta o provedor pela `external_reference` e só cria de novo, com a mesma referência, se não achar. Cada tentativa fica registrada.

É o que a documentação do Asaas pede ("Retries e idempotência", lida em 24/12/2026): não há cabeçalho de idempotência, timeout é resultado inconclusivo, a operação é reivindicada antes da chamada e a consulta é `GET /v3/payments?externalReference=`.

**Uma regra só para atraso.** A emissão leva o valor do dia e vale até o vencimento, se a cobrança ainda não venceu, ou só naquele dia, se já está em atraso. Multa e juros nunca vão ao provedor. Emissão vencida é cancelada lá e trocada na abertura seguinte; `payments:reconcile` cancela as que sobrarem. Opção descartada: principal com `fine` e `interest` do Asaas. Seriam duas contas (juros ao mês lá, ao dia aqui), todo pagamento em atraso sobraria ou faltaria em centavos, e depois de um parcial o provedor não sabe o que já foi abatido.

**Parcial.** No Asaas a cobrança tem um valor só. Parcial pelo provedor é uma emissão no valor que o locador aceita receber, criada por ele, que cancela a ativa. Boleto antigo pago depois de vencido também é parcial: falta a multa e os juros até a data do pagamento.

**Cancelamento.** Baixa manual, emissão de parcial, cancelamento da cobrança e `EndLease` cancelam a emissão ativa no provedor (`DELETE /v3/payments/{id}`). Se o provedor não responder, a vaga é liberada, a emissão fica marcada para cancelar e a conciliação repete.

**Pagamento que chega mesmo assim.** A baixa é gravada, porque o dinheiro entrou. `PaymentAllocation` abate até o devido e o resto vai para `payments.excess_cents`. O locador vê "excedente a devolver" e estorna pelo provedor ou registra a devolução, com motivo. Nada vira saldo.

### 16. O contrato encerra pela entrega das chaves, não pelo aceite

Opções: só o pedido do locatário, com o acerto aceito pelas duas partes; ou o fato registrado por quem tem o imóvel. Na primeira, o inquilino que some ou entrega as chaves sem abrir o sistema deixa o contrato cobrando para sempre, a régua avisando quem já saiu e as duas contas impossíveis de apagar. Escolha: `EndLease` grava a data da entrega das chaves, o motivo (fim do prazo, comum acordo, retomada, desocupação) e o autor. Vale a data, na hora.

`LeaseRules` recusa retomada antes do fim do prazo (art. 4º). Depois do prazo, a tela mostra os arts. 46, § 2º, e 47 e guarda em qual o locador se apoia; o sistema registra a declaração, não a julga, e não substitui a ação de despejo. Sem chaves entregues, a tela avisa do art. 66.

O acerto é outro registro, com a resposta do locatário: sem resposta, aceito ou contestado. Sem resposta, aparece como "não aceito". Contrato encerrado libera apagar a conta, com ou sem acerto aceito.

## Segurança

| Ameaça | Resposta |
|---|---|
| Trocar o número na URL ou na API | Política em toda rota, consulta a partir da pessoa, 404, matriz de acesso |
| Aviso de pagamento forjado ou repetido | Assinatura ou token conferido, releitura no provedor, chave única do evento |
| Locador assina no lugar do locatário ou do fiador | Convite só por e-mail, link nunca mostrado a quem convidou, assinatura só com e-mail confirmado, data da confirmação na trilha. Não confere documento, e a tela diz isso |
| Cobrança antecipada ou retomada no meio do prazo | `LeaseRules` recusa, citando o artigo |
| Valor adulterado no navegador ou no aplicativo | O servidor ignora valor recebido e recalcula |
| Arquivo malicioso | Só JPEG, PNG e WebP, com limite de tamanho; a imagem é regravada (some o que não é imagem); SVG recusado; nome gerado; disco privado, sem URL pública |
| Documento alheio | Download só por rota com política; cada acesso em `document_accesses` |
| Força bruta | Limite na entrada e na API |
| XSS | Blade com escape; CSP sem `unsafe-inline` nem `unsafe-eval` em `script-src`, com o Livewire em modo `csp_safe` |
| Token do aparelho roubado | Hash no servidor, validade, lista e revogação; cifrado no aparelho com chave do cofre; biometria para reabrir |
| Chave do provedor | Uma por locador, cifrada; nunca em log |
| Dado pessoal em log | CPF, e-mail e token mascarados; teste procura valores inteiros no log |
| Código do aplicativo é legível por quem abre o pacote | Nenhum segredo em `mobile/`; `.env` do aplicativo só traz a URL da API |
| Viagem no tempo em produção | `BusinessClock` só aceita data fixada em ambiente local e de teste |
| LGPD | Consentimento com versão do texto, exportação dos próprios dados, apagar conta anonimiza a pessoa e mantém contrato e recibo pelo prazo configurado |

## Falhas

| O que falha | O que acontece |
|---|---|
| Provedor fora do ar ou timeout ao criar a emissão | A cobrança existe aqui; a tela diz que Pix e boleto não puderam ser gerados e deixa tentar de novo. A nova tentativa consulta pela referência externa antes de criar |
| Cobrança aberta em dois aparelhos ao mesmo tempo | Uma emissão; o segundo recebe a mesma |
| Pix antigo pago depois da baixa manual, do parcial ou do encerramento | A emissão foi cancelada no provedor; se o dinheiro entrar mesmo assim, vira excedente a devolver, visível para o locador |
| Locatário some ou entrega as chaves sem abrir o sistema | O locador registra o encerramento; cobrança e régua param na data |
| Contrato enviado com erro | O locador cancela o envio, ou o locatário recusa; a versão fica guardada e não aceita assinatura |
| Releitura falha ao receber o aviso | 5xx, evento sem `processed_at`, o provedor reenvia |
| Aviso nunca chega | `payments:reconcile`, agendado, acha o pagamento |
| Aviso chega duas vezes ou em 40 processos | Uma baixa, um recibo |
| E-mail fora do ar | A baixa fica; o aviso continua na caixa de saída |
| Geração mensal roda duas vezes ou não roda um dia | Não duplica; no dia seguinte gera o que faltou |
| PDF falha na ativação | A transação desfaz; o contrato continua aguardando e a ativação pode ser repetida |
| Servidor em UTC perto da meia-noite | Vencimento e atraso usam o dia de Brasília |
| Aplicativo sem internet | Mostra o que já carregou, com a data; ação que precisa de rede diz isso |
| Rede cai no meio do envio da foto | O job repete; o servidor aceita o mesmo `client_uuid` uma vez |
| Token vencido ou revogado | 401; o aplicativo apaga o token e volta à entrada |
| Biometria negada ou indisponível | Não abre; oferece a senha do aparelho ou a da conta |

## Direção visual

Chaveiro e papel de contrato. Duas áreas do mesmo sistema, com ritmo diferente.

- **Ideia que só serve a este projeto:** o contrato é uma folha de papel, e ao lado dela corre a linha do tempo dos meses. Cada mês é uma etiqueta de chaveiro, com furo e argola de latão. Quando o pagamento entra, a etiqueta recebe o carimbo verde, à vista de quem olha. Mês em atraso fica com a etiqueta em lacre; mês futuro, só o contorno.
- **Locador:** denso. Tabela com números alinhados, valores do mês no topo, contrato e linha do tempo como imagem principal.
- **Locatário:** uma coisa por vez, pensada primeiro em 375 px. Abre em quanto pagar e quando, com o Pix logo abaixo.
- **Tipografia:** Fraunces (OFL, WOFF2 em `public/fonts/` com `OFL.txt`) nos títulos e nos valores grandes. Fonte do sistema no texto. Números com `tabular-nums`. Hash e código Pix em monoespaçada do sistema.
- **Movimento com função:** o carimbo cai na etiqueta quando a baixa chega; a folha trava com um vinco quando o contrato é enviado. CSS e WAAPI. Com `prefers-reduced-motion`, o estado muda sem animação.
- **Ícones:** um conjunto só (Lucide, ISC), em SVG dentro do repositório.
- **Simulado:** faixa com listras diagonais em latão e tinta, sempre visível na cobrança, no Pix, no boleto e no PDF. Não usa cor fora da paleta.
- **Proibido:** cartões iguais em grade, gradiente, bolinha decorativa, emoji em título.

### Tokens

Ponto de partida. A T2 mede o contraste com o axe e ajusta; os nomes não mudam depois dela.

| Token | Claro | Escuro | Uso |
|---|---|---|---|
| `--color-page` | `#F4ECD8` | `#0B1A14` | fundo |
| `--color-paper` | `#FBF6E9` | `#12261D` | folha, cartão, tabela |
| `--color-ink` | `#1C1A14` | `#F4ECD8` | texto |
| `--color-ink-soft` | `#4F4A3C` | `#C9BFA5` | texto secundário |
| `--color-rule` | `#D9CBA8` | `#2A4335` | linhas e bordas |
| `--color-bottle` | `#1B4332` | `#7FC8A0` | cor principal, botão, carimbo de pago |
| `--color-on-bottle` | `#FBF6E9` | `#0B1A14` | texto sobre a principal |
| `--color-brass` | `#B08D3C` | `#D4B25A` | argola, filete, foco; nunca texto pequeno no claro |
| `--color-brass-ink` | `#7A5F1E` | `#D4B25A` | texto em latão |
| `--color-seal` | `#9B2C1F` | `#F0907F` | atraso e erro |

Medidas: raio 2 px no papel e 999 px na etiqueta; espaçamento em passos de 4 px; linha de tabela com 40 px no locador e alvo de toque de 48 px no locatário; largura de leitura de 68 caracteres no contrato; sombra só na folha do contrato.

No aplicativo, os mesmos nomes entram no tema do `mobile-ui` (primária, superfície, sobre a superfície), claro e escuro. Barra, abas, folhas e gesto de voltar são os de cada sistema; a identidade vem da cor, da etiqueta do mês e do carimbo.

## O que já foi provado e o que não foi

- Provado neste Mac: tela nativa testada em PHP sem SDK (`docs/prototype/native-screen-test/`); plugin local criado sem licença, biometria pela fachada do núcleo e token cifrado com `Crypt` (`docs/prototype/native-biometrics-and-vault/`).
- Conferido na fonte em 24/12/2026: versões no Packagist e no npm; artigos 4º, 6º, 9º, 17, 20, 22, 23, 37, 38, 42, 43, 46, 47 e 66 da Lei 8.245/1991 e artigos 1.647 e 1.649 do Código Civil no site do Planalto; "Retries e idempotência", listar e excluir cobrança na documentação do Asaas; documentação da versão 4 do NativePHP (arquitetura, segurança, autenticação, plugins, fila, links, banco, publicação).
- Não provado: compilar e rodar o aplicativo em Android e iOS; o Swift e o Kotlin da biometria; notificação em aparelho; o Asaas com conta de verdade. Dependem do CI no GitHub e do dono.
