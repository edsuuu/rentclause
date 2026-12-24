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
| `app/Domain` | PHP puro, sem Laravel, sem banco, sem relógio: `Money`, `Competence`, `DueDate`, `LateFees`, `Proration`, `PaymentAllocation`, `LeaseRules`, `ExitFine`, `Adjustment`, `Settlement`, `ContentHash`, `BrCode` | nada |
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
| `invitations` | Convite do locatário e do fiador: hash do token, validade, uso | token único, `used_at` |
| `leases` | O contrato: partes, imóvel, estado, **uma coluna `guarantee_type`** | uma garantia por desenho |
| `lease_versions` | Conteúdo travado (JSON canônico), SHA-256, PDF e hash do PDF. Aditivo é uma versão nova | `(lease_id, number)` única; sem `UPDATE` depois de travada |
| `lease_terms` | Valor e itens vigentes a partir de uma data (reajuste e aditivo criam linha nova) | `(lease_id, starts_on)` única |
| `signatures` | Quem assinou qual versão: nome, CPF, e-mail, IP, agente, UTC e hash assinado | `(lease_version_id, user_id)` única |
| `charges`, `charge_items` | Cobrança por competência; aluguel, condomínio, IPTU e desconto em linhas | `(lease_id, competence)` única |
| `payments` | Baixa: do provedor ou manual com motivo e autor | `(provider, provider_payment_id)` única |
| `payment_events` | Cada aviso recebido | `event_key` única, `processed_at` |
| `refunds` | Estorno total ou parcial | soma limitada ao pago por `UPDATE` condicional |
| `receipts`, `receipt_counters` | Recibo numerado por locador | `payment_id` única; `(landlord_id, number)` única |
| `notices` | Caixa de saída da régua de e-mails | `(charge_id, kind)` única, `sent_at` |
| `payment_accounts` | Chave do provedor de cada locador, cifrada | uma por locador |
| `inspections`, `inspection_rooms`, `inspection_photos` | Vistoria de entrada e de saída | `client_uuid` única por foto |
| `maintenance_requests`, `maintenance_messages` | Chamado e conversa | |
| `exit_requests`, `settlements` | Pedido de saída e acerto final | um acerto por contrato |
| `documents`, `document_accesses` | Arquivo no disco privado e quem abriu | |
| `devices` + tokens do Sanctum | Aparelho, token e registro de notificação | token com hash, revogável |
| `consents`, `audit_log` | Consentimento com a versão do texto; ações sensíveis | |

Nenhuma tabela guarda saldo de ninguém.

## Fluxos

**Contrato.** `DraftLease` monta o conteúdo pelo modelo e passa por `LeaseRules`, que recusa cláusula contrária à lei citando o artigo. `LockVersion` gera o JSON canônico, calcula o SHA-256 e trava. `SignVersion` confere a senha de quem assina, grava a trilha e o hash assinado. Com todas as assinaturas, `ActivateLease` gera o PDF uma vez, grava no disco privado com o hash do arquivo e chama `GenerateCharges` para a primeira competência.

**Cobrança do mês.** O agendador chama `GenerateCharges` todo dia. Para cada contrato ativo e cada competência devida, insere a cobrança; a restrição única faz a segunda tentativa não inserir nada. O valor vem do `lease_terms` vigente no primeiro dia da competência.

**Pagamento.** O locatário abre a cobrança; `StartPayment` pede Pix e boleto ao `PaymentGateway` com o valor do dia, calculado por `AmountDue`. O provedor avisa o `WebhookController`, que confere a assinatura, grava o `payment_event` e chama `PaymentSync`. O `PaymentSync` **relê o pagamento no provedor**, grava a baixa (inserção protegida pela chave única), reparte o valor com `PaymentAllocation`, emite o recibo com o próximo número do locador e põe o aviso na caixa de saída. Só então marca `processed_at`. `payments:reconcile` faz o mesmo caminho para aviso que nunca chegou.

**Tela do locador.** O painel usa `wire:poll` de 5 s e redesenha a linha do tempo quando a baixa aparece.

**Aplicativo.** Entra com e-mail e senha em `POST /api/v1/auth/token`, recebe um token do aparelho, cifra com `Crypt` e guarda no SQLite do aparelho. Cada tela chama o `RentclauseClient`; a resposta vai para o `ResponseCache` com a data. Foto de vistoria vira um job na fila `database` do aparelho, com um `client_uuid` gerado no momento da foto.

## API `/api/v1`

- JSON. Dinheiro em inteiros `_cents`, datas `YYYY-MM-DD`, instantes em UTC ISO-8601, erros no formato de validação do Laravel.
- Mudança compatível entra na v1; mudança que quebra cria a v2. `docs/api.md` descreve, e `docs/api/examples/*.json` são conferidos pelos testes do servidor e usados como resposta nos testes do aplicativo.
- Token do Sanctum por aparelho, com nome e plataforma, validade de 90 dias, hash no banco. `GET /devices` lista, `DELETE /devices/{id}` revoga, na web e no aplicativo. Revogado responde 401.
- Limite: 5 tentativas de entrada por minuto por e-mail e IP; 60 chamadas por minuto por token.
- Recursos: `auth/token`, `me`, `devices`, `tenant/next-charge`, `charges`, `charges/{id}/payment`, `receipts` e `receipts/{id}/pdf`, `leases`, `leases/{id}/pdf`, `leases/{id}/versions/{n}/signatures`, `landlord/month`, `properties`, `maintenance-requests` e mensagens, `inspections` com `PUT .../photos/{client_uuid}`, `leases/{id}/exit-requests`, `devices/current/push-token`.
- Envio de foto é `PUT` com o `client_uuid` na rota: repetir o envio devolve a mesma foto.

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

Opções: trava de linha (`lockForUpdate`), trava de aplicação, restrição no banco. O SQLite não tem trava de linha, então o teste local passaria sem provar nada. Escolha: chave única para inserções (cobrança, baixa, evento, recibo, foto) e `UPDATE ... WHERE` com contagem de linhas afetadas para contadores e limites (número do recibo, total estornado). Vale igual em SQLite, PostgreSQL e MySQL. Cada garantia tem teste com processos de verdade e contraprova: sem a restrição, o teste falha.

### 4. O aviso de pagamento nunca é a fonte

Opções: confiar no corpo do aviso ou reler no provedor. O Asaas não assina o corpo com HMAC, só manda um token no cabeçalho. Escolha: o aviso só diz "olhe este pagamento"; o valor, o estado e a data vêm da releitura. Repetido, atrasado ou fora de ordem levam ao mesmo estado. O evento só ganha `processed_at` depois de a baixa estar gravada: se a releitura falha, a resposta é 5xx e o reenvio conclui. O simulado assina com HMAC e carimbo de tempo para o teste de assinatura errada e vencida existir.

### 5. Contrato travado por hash, PDF gravado uma vez

Opções: gerar o PDF a cada pedido ou guardar. PDF gerado de novo muda de bytes entre versões da biblioteca, e o hash deixaria de bater. Escolha: o hash que as partes assinam é o do JSON canônico da versão (chaves ordenadas, UTF-8, sem espaço); o PDF é gerado uma vez na ativação, gravado com o próprio SHA-256 e nunca refeito. `contracts:verify` confere os três: conteúdo, assinaturas e arquivo. PDF com `dompdf` (PHP puro, LGPL, citado no `NOTICE`), e não Chrome no servidor.

### 6. Assinatura eletrônica simples, feita aqui

Opções: integrar provedor de assinatura, exigir ICP-Brasil, ou registrar o aceite aqui. O pedido define a terceira. Quem assina está autenticado, repete a senha e marca o aceite; ficam nome, CPF, e-mail, IP, agente, data e hora e o hash assinado. O modelo traz a cláusula em que as partes admitem essa forma (MP 2.200-2/2001, art. 10, § 2º). A tela e o README dizem o que ela é e o que não é.

### 7. Atualização da tela: consulta periódica

Opções: WebSocket (Reverb) ou `wire:poll`. O critério é a baixa aparecer em até 10 s sem recarregar. `wire:poll` de 5 s cumpre sem processo extra para quem instala. Troca-se por WebSocket quando houver conversa em tempo real, que está fora da v1.

### 8. Provedor real: Asaas, com a conta de cada locador

Opções: Asaas, Mercado Pago, Pagar.me, Efí. Escolha do Asaas: Pix e boleto na mesma cobrança, multa e juros na própria cobrança, ambiente de teste aberto, referência externa para ligar ao nosso identificador. Cada locador põe a chave da própria conta, cifrada no banco: o dinheiro vai do locatário para a conta do locador e o sistema nunca o segura. Sem subconta nem divisão de pagamento, que ficam com o repasse de imobiliária, fora da v1. Como o provedor calcula multa e juros por conta própria, vale o valor pago lido de lá; diferença aparece como parcial ou excedente a devolver.

### 9. Régua de avisos como caixa de saída

Opções: disparar e-mail dentro da baixa, fila com trabalhador, ou tabela `notices` enviada pelo agendador. Escolha: tabela. E-mail fora do ar não desfaz baixa, cada aviso sai uma vez pela chave única, e quem instala não precisa manter trabalhador de fila.

### 10. Papéis por relação, 404 para o que não é seu

Não há coluna de papel. Locador é quem tem imóvel; locatário e fiador são partes de um contrato; administrador tem linha em `property_managers`. Toda consulta parte da pessoa autenticada, e a política devolve 404, não 403, para não confirmar que o documento existe. A matriz de acesso lista cada rota contra cada tipo de pessoa; rota fora da matriz reprova o teste.

### 11. Sem internet no aplicativo: cache de respostas e fila do Laravel

Opções: banco local sincronizado ou cache de leitura com fila de envio. Sincronizar contrato e dinheiro nos dois sentidos traria conflito de regra para o aparelho. Escolha: leitura mostra a última resposta guardada, com a data; a única escrita sem internet é a foto de vistoria, como job na fila `database` que o NativePHP já roda no aparelho. O job reenvia até dar certo; o servidor deduplica pelo `client_uuid`; a foto local só é apagada depois da confirmação.

### 12. Compilação do aplicativo no GitHub Actions

Opções: Bifrost (serviço pago do NativePHP), máquina do dono, GitHub Actions. O pedido define o CI: Android em Linux, iOS em macOS. Os fluxos rodam por `workflow_dispatch` e em mudança de `mobile/**`, com cancelamento do anterior, porque macOS em repositório privado gasta mais minutos. Nada disso roda antes de o dono publicar.

### 13. Bancos

SQLite no desenvolvimento, com WAL, `busy_timeout` e transação `IMMEDIATE`. PostgreSQL 18 e MySQL 8.4 no CI. Neste Mac não há servidor de banco: a corrida em PostgreSQL usa o binário do pacote `@embedded-postgres/darwin-arm64` 18.7.0-beta.19, travado em `tools/pg/`, iniciado por script PHP.

## Segurança

| Ameaça | Resposta |
|---|---|
| Trocar o número na URL ou na API | Política em toda rota, consulta a partir da pessoa, 404, matriz de acesso |
| Aviso de pagamento forjado ou repetido | Assinatura ou token conferido, releitura no provedor, chave única do evento |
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
| Provedor fora do ar ao criar a cobrança | A cobrança existe aqui; a tela diz que Pix e boleto não puderam ser gerados e deixa tentar de novo |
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
- Conferido na fonte em 24/12/2026: versões no Packagist e no npm; artigos 4º, 6º, 17, 20, 22, 37, 38, 42, 43, 46 e 47 da Lei 8.245/1991 no site do Planalto; documentação da versão 4 do NativePHP (arquitetura, segurança, autenticação, plugins, fila, links, banco, publicação).
- Não provado: compilar e rodar o aplicativo em Android e iOS; o Swift e o Kotlin da biometria; notificação em aparelho; o Asaas com conta de verdade. Dependem do CI no GitHub e do dono.
