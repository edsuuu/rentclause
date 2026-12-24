# rentclause: plano de implementação

> Para quem executa: tarefa por tarefa, com teste primeiro. Leia antes `../programa/pedidos/rentclause.md` (vale mais que este plano), `docs/objetivo.md` e `docs/arquitetura.md`. Este plano não repete o que está lá.

**Objetivo:** aluguel de imóvel residencial do contrato ao recibo, com área do locador, área do locatário e aplicativo para Android e iOS, sem cobrar nem dar baixa duas vezes e sem abrir documento alheio.

**Stack:** PHP 8.4, Laravel 13.49.0, Livewire 4.4.13, Fortify 1.45.0, Sanctum 4.5.0, dompdf 3.1.6, bacon-qr-code 3.1.1, Tailwind 4.3.5, Vite 8.4.6, SQLite no desenvolvimento, PostgreSQL 18 e MySQL 8.4 no CI. Aplicativo em `mobile/`: Laravel 13.49.0 com NativePHP Mobile 4.10.2 e `nativephp/mobile-ui` 0.12.2 (telas nativas em SwiftUI e Compose, escritas em Blade). Teste: Pest 5.5.0, Larastan 3.16.0, Pint 1.33.0, Playwright 1.66.1 (Chromium, Firefox e WebKit dentro de `node_modules`), `embedded-postgres` só em `tools/pg/`, Maestro só no CI. Provedor de pagamento real: Asaas (API v3).

**Skills:** `ponytail`, `clean-code`, `clean-architecture`, `system-design`, `style-edsu`, `laravel-best-practices`. Nas telas e na página, `front-end-design-system`.

## Fluxo

T1 fio completo na web e API mínima → (T2 identidade e áreas ∥ T3 dinheiro completo) → (T4 telas do dinheiro, vistoria, chamados e conta ∥ T5 contrato e ciclo de vida) → T6 API completa e aplicativo, caminho principal → (T7 aplicativo: câmera, fila, lojas e CI ∥ T8 jornadas, repositório, CI e página) → T9 QA

Resultado esperado: os 51 critérios de `docs/objetivo.md` com comando e saída em `docs/validacao.md`, `site/` com prints e vídeo do produto, e o critério 48 marcado como não provado enquanto o CI do GitHub não tiver rodado.

## Regras globais

- Prefixos usados nas provas. Servidor não usa `vez`.
  - `HEAVY` = `CARGO_BUILD_JOBS=2 GOMAXPROCS=2 python3 ../programa/bin/vez pesado 3`: `composer check`, `composer race`, `composer race:pg`, `npm ci`, e os mesmos em `mobile/`.
  - `BUILD` = `python3 ../programa/bin/vez rentclause 1 python3 ../programa/bin/vez pesado 3`: `npm run build` e `npm run e2e` (que faz o build antes). Uma vaga só para o projeto: esses comandos escrevem em `public/build` e sobem o servidor do teste.
  - `SCREEN` = `python3 ../programa/bin/vez rentclause 1 python3 ../programa/bin/vez tela 1`: prints e vídeo, sempre com navegador sem janela e perfil próprio em pasta temporária. Nunca a tela do dono.
- A fila `pesado` anda devagar (havia 28 comandos esperando em 24/12/2026). Durante a tarefa, rode só os testes do que mudou; a prova inteira, uma vez no fim.
- Portas, só em `127.0.0.1`: 4760 servidor de desenvolvimento; 4761 servidor do teste de navegador (`E2E_PORT`); 4762 o mesmo para a segunda tarefa de um par; 4763 servidor substituto do Asaas e do envio de notificação; 4764 PostgreSQL da corrida; 4765 servidor real para o teste de integração do aplicativo; 4766 `site/`; 4767 a 4769 livres. Quem sobe processo encerra pelo PID, em `finally` ou `trap`, mesmo quando o teste falha, e confere no fim.
- Temporários só em `mktemp -d /private/tmp/rentclause-XXXXXX`. Apagar só pelo caminho escrito por extenso.
- Nenhuma dependência além da stack. Versões exatas; `composer.lock` e `package-lock.json` versionados, na raiz e em `mobile/`.
- Não instalar Xcode, Android Studio, SDK, Flutter nem emulador neste Mac. Nenhuma tarefa faz push: os fluxos do CI são escritos, conferidos por `node tools/check-workflows.mjs` e ficam como não provados até o dono publicar.
- Dinheiro é `int` em centavos, em coluna terminada em `_cents`. Nenhum `float` no caminho do dinheiro. A conversão para reais com vírgula acontece só na tela e no adaptador do provedor.
- "Hoje" e "agora" vêm só de `BusinessClock` (dia em `America/Sao_Paulo`). Nenhum `now()` ou `today()` solto em regra de contrato ou de dinheiro.
- Contrato, cobrança e pagamento só mudam por `app/Services`. Garantia de concorrência é restrição única ou `UPDATE` condicional com linhas afetadas, nunca `lockForUpdate()` sozinho.
- Teste de corrida não usa `RefreshDatabase` nem `:memory:`: banco em arquivo ou PostgreSQL, com `migrate:fresh`.
- Rota nova entra na matriz de acesso (`tests/Feature/Security/AccessMatrixTest.php`): rota fora da matriz reprova o teste.
- As migrações deste projeto novo estão autorizadas pelo dono. Tabela ou coluna fora de `docs/arquitetura.md`: registre o motivo antes de criar.
- Estilo `style-edsu`: `declare(strict_types=1)`, classes `final`, retorno cedo, sem abreviação, `Log::channel(...)`, rota de tela com `Route::view()` e Blade intermediária, `mount()` primeiro e `render()` por último, sem `@php` na Blade, classe condicional com `@class`. Código, arquivos, comandos e chaves em inglês; o que a pessoa lê, em português. Na tela: locador, locatário (ou inquilino), fiador. Nunca contratante nem contratado.
- Dados de exemplo fictícios: nomes, CPF gerado (válido no dígito, de faixa de teste), endereços e e-mails `@example.com`. Nada do dono, nenhum caminho pessoal, nenhum segredo, em arquivo, print, vídeo ou commit.
- Decisão tomada durante a tarefa vai em `docs/decisions/T<n>.md` (um arquivo por tarefa).
- Commits locais, pequenos, uma linha (`feat: ...`, `fix: ...`, `docs: ...`), só com os seus arquivos (`git commit -- <arquivos>`), sem coautoria de IA, sem reescrever histórico. O projeto funciona em cada commit: a cota pode acabar a qualquer momento.
- Simplificação consciente leva comentário `ponytail:` com o teto e a saída. O que não foi executado é escrito como não testado.
- Quem entrega tela da web roda `tools/media/shots.mjs <grupo>`, olha as imagens em 375, 768 e 1440 px, nos dois temas, corrige e guarda em `docs/evidence/design/`. O teste de navegador da tela roda na matriz do critério 39.

## Quem mexe em quê nas tarefas paralelas

| Par | Uma | Outra |
|---|---|---|
| T2 ∥ T3 | T2: `resources/**`, `public/**`, `app/Livewire/**`, `app/Services/{Properties,Invitations}/**`, modelos e migrações de imóvel, foto e convite, `routes/web.php` e os arquivos de rota por área, `tools/media/**`, `tests/Feature/{Properties,Invitations,Screens}/**`, `tests/e2e/**` menos `thread.spec.ts`. Teste de navegador na porta 4761 | T3: `app/Domain/**`, `app/Services/{Billing,Notices}/**`, `app/Gateways/**`, `app/Http/Controllers/WebhookController.php`, `app/Console/**`, modelos e migrações de cobrança, pagamento, recibo e aviso, `config/**`, `routes/{webhooks,console}.php`, `tools/pg/**`, `tests/{Unit,Race}/**`, `tests/Feature/{Billing,Payments,Notices}/**`. Não roda build nem teste de navegador |
| T4 ∥ T5 | T4: `app/Livewire/{Landlord,Tenant}/{Billing,Inspections,Maintenance}/**`, `app/Livewire/{Account,Managers}/**` e as views, `app/Services/{Inspections,Maintenance,Managers,Privacy,Access}/**`, modelos e migrações dessas áreas, `routes/{billing,inspections,maintenance,account}.php`, `tests/Feature/{Inspections,Maintenance,Managers,Privacy,Access}/**`, `tests/e2e/{billing,inspection,maintenance,account}.spec.ts`. Porta 4761 | T5: `app/Domain/{LeaseRules,ExitFine,Adjustment,Settlement}.php`, `app/Services/Leases/**`, `app/Livewire/**/Leases/**` e as views, `resources/views/contracts/**`, `app/Console/Commands/{VerifyContract,LeaseDeadlines}.php`, modelos e migrações de contrato, saída e acerto, `routes/leases.php`, `tests/Unit/Leases/**`, `tests/Feature/Leases/**`, `tests/e2e/lease.spec.ts`. Porta 4762 |
| T7 ∥ T8 | T7: `mobile/**`, `.github/workflows/mobile-*.yml`, `docs/store/**`, `tools/media/app-icons.mjs`, `tools/check-workflows.mjs`. Porta 4765 | T8: `tests/**` menos `tests/Feature/Api/**`, `site/**`, `README.md`, `README.en.md`, `LICENSE`, arquivos de comunidade, `.github/**` menos `mobile-*.yml`, `docs/{first-tasks,owner-runbook}.md`, `tools/check-release.sh`, e correções em `app/**` com o teste que pegou. Portas 4761 e 4766 |

`resources/css/app.css` (tokens), `resources/views/components/{ui,icon,layouts}/**` e a navegação ficam congelados depois da T2, que já cria todas as rotas nomeadas das duas áreas. Faltou componente: crie no espaço da sua tarefa e registre. As assinaturas públicas dos serviços da T1 e da T3 não mudam depois de entregues: parâmetro novo entra opcional. Migrações de tarefas paralelas tocam tabelas diferentes. Em tarefa paralela, falha em arquivo da outra não é sua: confira com `git status` e rode a prova de novo no fim.

## Tarefas

### T1: fio completo na web, do contrato assinado ao recibo, e a API que o aplicativo usa

- **Papel, modelo, effort:** dev-back, opus, high. **Depende de:** nada.
- **Arquivos:** projeto Laravel (criado numa pasta temporária e trazido para cá, preservando `docs/` e `.git`); `.env.example`, `.env.testing`; `config/rentclause.php`, `config/database.php` (SQLite com WAL, `busy_timeout` e transação IMMEDIATE), `config/livewire.php` com `csp_safe`; migrações de `users` (com CPF), `properties`, `leases` (uma coluna `guarantee_type`), `lease_versions`, `lease_terms`, `signatures`, `charges` (única por contrato e competência), `charge_items`, `payments` (única por provedor e identificador), `payment_events` (com `event_key` única e `processed_at`), `receipts` (única por pagamento e por locador e número), `fake_charges`, `documents`, tokens do Sanctum; `app/Support/BusinessClock.php`; `app/Domain/{Money,Competence,DueDate,ContentHash,BrCode}.php`; `app/Services/Leases/{DraftLease,LockVersion,SignVersion,ActivateLease}.php`; `app/Services/Billing/{GenerateCharges,StartPayment,PaymentSync,IssueReceipt}.php`; `app/Services/Documents/{ContractPdf,ReceiptPdf,DocumentStore}.php`; `app/Gateways/{PaymentGateway,FakeGateway}.php`; `app/Http/Controllers/{WebhookController,DocumentController,SimulatorController}.php`; `app/Http/Api/V1/{Auth,Me,Charge,Receipt,Lease,Device}Controller.php`, `app/Http/Resources/**`; `app/Policies/**`; `app/Livewire/**` e views simples (entrar, painel do locador com `wire:poll`, criar contrato, ver e assinar, início do locatário com Pix e QR, recibos, página do simulador); `routes/{web,api,webhooks,console}.php`; `database/seeders/**`; `docs/api.md`, `docs/api/examples/*.json`; `composer.json` (scripts `setup`, `check`, `race`), `package.json`, `playwright.config.ts`; `tests/Unit/**`, `tests/Feature/**`, `tests/Feature/Security/AccessMatrixTest.php`, `tests/Race/**`, `tests/e2e/thread.spec.ts`.
- **Resultado:** numa instalação nova, com dois navegadores: o locador cria o contrato de um imóvel já cadastrado pelo modelo mínimo, envia (a versão trava e ganha hash), locador e locatário assinam repetindo a senha, o contrato fica ativo e a cobrança da competência nasce. O locatário vê valor, vencimento, Pix copia e cola e QR, marcados como simulado, e paga na página do simulador. O aviso assinado chega, o `PaymentSync` relê a cobrança no provedor, grava a baixa e emite o recibo. O painel do locador mostra a baixa sem recarregar e o recibo em PDF abre nas duas áreas. O PDF do contrato sai com hash e trilha, gravado uma vez em disco privado. A API `/api/v1` entrega: entrar e criar token do aparelho, quem sou e meus papéis, próxima cobrança, lista de cobranças, recibo em PDF, contrato, lista e revogação de aparelhos. As telas rodam com a CSP do critério 38.
- **Testes que não podem faltar:** aviso repetido com 40 processos termina em 1 baixa e 1 recibo; geração da cobrança duas vezes e com 20 processos; contraprova de que a corrida falha se a restrição única for retirada; assinatura do aviso errada e vencida; a releitura no provedor falha no primeiro aviso (5xx) e o reenvio conclui; versão travada recusa edição pelo serviço; contrato não ativa com assinatura faltando; coluna de dinheiro só inteira; CRC16 do código Pix contra um exemplo conhecido; locatário de outro contrato recebe 404 no contrato, na cobrança, no recibo e no PDF, pela web e pela API; token revogado responde 401; os exemplos de `docs/api/examples/` são conferidos contra as respostas reais; o e2e `thread` falha com qualquer violação de CSP no console.
- **Prova:** `HEAVY composer check && HEAVY composer race && BUILD npm run e2e -- thread`
- **Critérios:** 1, 2, 8, 13, 14, 20, e o esqueleto de 9, 10, 23, 24, 35, 36 e 41.

### T2: identidade, sistema de design e as duas áreas

- **Papel, modelo, effort:** dev-front, opus, high. **Depende de:** T1.
- **Arquivos:** os do par T2 ∥ T3; `resources/css/app.css` (tokens em `@theme`, claro e escuro); `public/fonts/` (Fraunces WOFF2 e `OFL.txt`); `resources/views/components/{ui,icon,layouts}/**`; rota e views de `/design-system` (só local); `resources/js/timeline.js`; `app/Services/Properties/StorePropertyPhoto.php`, `app/Services/Invitations/{InviteTenant,AcceptInvitation}.php`; `tools/media/shots.mjs` e `tools/media/groups/{landlord,tenant}.json`; `tests/e2e/support/matrix.ts`; `docs/evidence/design/**`.
- **Resultado:** as telas da T1 deixam de parecer exercício. Painel do locador denso, com o contrato em papel e a linha do tempo dos meses ao lado: cada mês é uma etiqueta de chaveiro que ganha o carimbo verde quando o pagamento entra, à vista de quem olha. Área do locatário pensada primeiro para 375 px, uma coisa por vez, começando por quanto pagar e quando. Troca de área para quem é locador e locatário. Imóveis com endereço e fotos enviadas, validadas e regravadas. Convite do locatário por link com validade e uso único. Tema claro e escuro. Todas as rotas nomeadas das duas áreas existem, e as que ainda não têm tela mostram o estado vazio. Vazio, carregando, erro, sucesso, texto longo e muitos dados em cada tela.
- **Testes que não podem faltar:** foto falsa, de 20 MB e SVG recusadas; convite vencido, usado e de outro e-mail recusados; a linha do tempo mostra o mês pago depois do aviso, sem recarregar; nenhuma tela com rolagem lateral a 320 px; contraste AA nos dois temas (axe); teclado alcança tudo; com `prefers-reduced-motion` e sem JavaScript o conteúdo continua legível.
- **Prova:** `HEAVY composer check && BUILD npm run e2e -- landlord tenant && SCREEN node tools/media/shots.mjs landlord tenant`, mais os prints olhados um a um em 375, 768 e 1440 px, nos dois temas.
- **Critérios:** 4, 5, 39 e 40 (telas existentes), e a tela dos critérios 2 e 24.

### T3: dinheiro completo

- **Papel, modelo, effort:** dev-back, opus, xhigh. **Depende de:** T1.
- **Arquivos:** os do par T2 ∥ T3; migrações de `refunds`, `notices`, `payment_accounts`, `receipt_counters` e colunas de multa e juros; `app/Domain/{LateFees,Proration,PaymentAllocation}.php`; `app/Services/Billing/{GenerateCharges,AmountDue,StartPayment,PaymentSync,RecordManualPayment,RefundPayment,IssueReceipt,ReconcilePayments}.php`; `app/Services/Notices/{QueueNotice,SendNotices}.php`, `app/Mail/**`; `FakeGateway` com boleto, pagamento parcial, estorno e os modos de teste "paga e derruba o aviso" e "avisa fora de ordem"; `app/Gateways/Asaas/{AsaasGateway,AsaasClient}.php`; `app/Console/Commands/{GenerateCharges,SendNotices,ReconcilePayments}.php` e o agendador; `tools/pg/**`; `tests/Feature/Invariants/**`; `docs/decisions/T3.md`.
- **Antes de escrever, conferir na documentação do Asaas e registrar:** caminho do QR do Pix e da linha digitável, campos do pagamento lido (valor pago, juros e multa cobrados, data), cliente obrigatório (`customer`) e como criá-lo, eventos do aviso e ordem, estorno, e o endereço de produção. Já conferido em 24/12/2026: `POST /v3/payments`, cabeçalho `access_token`, `fine.value` em percentual, `interest.value` em percentual ao mês, `externalReference`, sandbox em `api-sandbox.asaas.com`, aviso com cabeçalho `asaas-access-token` e `id` do evento para idempotência, sem assinatura HMAC.
- **Resultado:** os serviços cobrem itens separados (aluguel, condomínio, IPTU, desconto); vencimento no dia 31, fevereiro e dia de Brasília; primeiro e último mês proporcionais; troca de valor no meio do mês; multa e juros por dia; pagamento parcial com abatimento na ordem juros, multa, principal; estorno total e parcial; baixa manual com motivo; recibo numerado por locador, sem buraco nem repetição; boleto simulado com linha digitável; geração mensal pelo agendador; régua de avisos como caixa de saída (uma linha por aviso, envio repetível); conciliação; Asaas ligado por `.env`, com a chave de cada locador cifrada. Não toca em tela: a T4 liga.
- **Testes que não podem faltar:**
  - vencimento 31 em meses de 30, 28 e 29 dias; 23h50 e 00h10 de Brasília com relógio em UTC; contrato que começa no dia 31; proporcional que soma o mês inteiro, sem perder centavo;
  - reajuste com vigência no dia 15: a competência gerada fica, a seguinte muda;
  - multa e juros em 1, 30 e 400 dias, e o valor do dia igual no serviço, na API e no `FakeGateway`;
  - parcial em três pagamentos fecha a cobrança no centavo; pagamento maior que o devido não vira saldo: é recusado no simulado e registrado como excedente a devolver no real;
  - 20 pagamentos simultâneos de locatários do mesmo locador: recibos numerados de 1 a 20; 20 estornos parciais simultâneos não passam do pago;
  - avisos fora de ordem e aviso perdido achado pela conciliação;
  - geração e régua rodadas duas vezes e em paralelo: nada duplicado; o envio de e-mail lança exceção e a baixa continua;
  - Asaas com respostas gravadas na porta 4763: cria, lê, recebe aviso com token certo e errado, mesmo `id` de evento duas vezes; valor em reais montado sem `float`; log sem chave, CPF nem e-mail inteiros;
  - invariantes do critério 28 depois de carga aleatória com semente fixa.
- **Prova:** `HEAVY composer check && HEAVY composer race && HEAVY composer race:pg`
- **Critérios:** 14 a 23, 24 (boleto), 25, 26, 27, 28.

### T4: telas do dinheiro, vistoria, chamados, administrador e conta

- **Papel, modelo, effort:** dev-front, sonnet, high. **Depende de:** T2, T3.
- **Arquivos:** os do par T4 ∥ T5; migrações de `inspections`, `inspection_rooms`, `inspection_photos` (com `client_uuid` única), `maintenance_requests`, `maintenance_messages`, `property_managers`, `consents`, `document_accesses`, `audit_log`; `tools/media/groups/{billing,inspection,maintenance,account}.json`.
- **Resultado:** locador: quem pagou e quem deve, valor a receber no mês, atrasos, detalhe da cobrança com itens, multa e juros, baixa manual com motivo, estorno, recibos, conta do provedor (chave do Asaas, com o aviso de que o dinheiro vai direto para ela). Locatário: cobrança com Pix e boleto, histórico, recibos. Vistoria de entrada e de saída com fotos por cômodo, aceite das duas partes, trava e comparação lado a lado. Chamado com foto, estado e conversa. Administrador com as três permissões. Conta: consentimento, exportar dados, apagar conta com a regra de guarda, aparelhos com revogação. Toda foto e documento por rota com política, com o acesso registrado.
- **Testes que não podem faltar:** matriz de acesso com as rotas novas e o administrador com e sem cada permissão; URL direta de arquivo não existe; vistoria aceita recusa foto nova; a mesma `client_uuid` enviada três vezes deixa uma foto; apagar conta com contrato ativo é recusado e, depois de encerrado, anonimiza e mantém contrato e recibo; exportação traz só os dados da própria pessoa.
- **Prova:** `HEAVY composer check && BUILD npm run e2e -- billing inspection maintenance account && SCREEN node tools/media/shots.mjs billing inspection maintenance account`
- **Critérios:** 6, 19, 21, 22 e 24 (tela), 33, 34, 35, 36, 37, 38, 39 e 40 (estas telas).

### T5: contrato completo e ciclo de vida

- **Papel, modelo, effort:** dev-back, opus, high. **Depende de:** T2, T3.
- **Arquivos:** os do par T4 ∥ T5; migrações de cláusulas do modelo, fiador, caução, `exit_requests`, `settlements`; `resources/views/contracts/{template,addendum,adjustment,termination}.blade.php`; `tools/media/groups/lease.json`; `docs/decisions/T5.md` (artigo de cada regra, com a data da leitura no Planalto).
- **Resultado:** modelo com cláusulas e campos, prévia igual ao PDF, aviso de revisão por advogado e cláusula de aceite da assinatura eletrônica. Travas do critério 12 em `LeaseRules`, cada uma com o artigo na mensagem. Fiador convidado e assinando quando a garantia é fiança. Aditivo como versão nova assinada. Reajuste com aviso 30 dias antes, percentual informado pelo locador, termo gravado e `lease_terms` novo. Renovação por aditivo; fim do prazo sem ação vira prazo indeterminado. Pedido de saída do locatário com a multa proporcional calculada e mostrada antes de confirmar. Acerto final com pendências, proporcional, multa, reparos e caução, aceito pelas duas partes. `contracts:verify`. Telas de contrato nas duas áreas e a do fiador.
- **Testes que não podem faltar:** cada trava do critério 12, aceitando o limite e recusando um centavo ou um dia além; a coluna única de garantia impede a segunda no banco; multa de saída na metade e no último dia do prazo, e a dispensa por transferência; reajuste aos 11 meses e 29 dias recusado, aos 12 meses aceito, e índice negativo mantém o valor se a cláusula disser; aditivo não altera o hash do original; PDF baixado duas vezes com os mesmos bytes e `contracts:verify` acusando arquivo trocado; contrato encerrado não gera cobrança; acerto que dá saldo a favor do locatário fica como valor a devolver, sem cobrança; a busca por "validade garantida" não acha nada.
- **Prova:** `HEAVY composer check && E2E_PORT=4762 BUILD npm run e2e -- lease && E2E_PORT=4762 SCREEN node tools/media/shots.mjs lease`
- **Critérios:** 7, 9, 10, 11, 12, 17 (aditivo), 29, 30, 31, 32, 39 e 40 (estas telas).

### T6: API completa e aplicativo, caminho principal dos dois papéis

- **Papel, modelo, effort:** dev-back, opus, high. **Depende de:** T4, T5.
- **Arquivos:** `app/Http/Api/V1/**`, `app/Http/Resources/**`, `routes/api.php`, `app/Services/Push/**`, `app/Gateways/Push/{PushSender,LogPushSender,FcmPushSender}.php`, migração de `devices`; `docs/api.md`, `docs/api/examples/**`, `tests/Feature/Api/**`; `mobile/**`: projeto Laravel com NativePHP, `app/NativeComponents/{Auth,Tenant,Landlord,Shared}/**`, `resources/views/native/**`, `app/Api/RentclauseClient.php`, `app/Offline/ResponseCache.php`, `routes/mobile.php`, `config/nativephp.php`, tema com os tokens do projeto, `tests/Feature/**`, `tests/Integration/**`; `docs/decisions/T6.md`.
- **Primeiro passo:** refazer o protótipo de `docs/prototype/native-screen-test/` dentro de `mobile/` e ler, na documentação da versão 4, as páginas de roteamento, autenticação, cofre, biometria, links, tema e teste. O que a documentação desmentir deste plano é registrado antes de seguir.
- **Resultado:** a API cobre tudo que as duas áreas fazem (imóveis, contratos, assinatura, cobranças, início de pagamento, recibos, chamados, vistoria com envio de foto por `client_uuid`, pedido de saída, resumo do mês do locador, aparelhos, registro para notificação), sempre pelos mesmos serviços da web, com limite de requisições. O servidor envia a notificação de cobrança e de pagamento pelo `PushSender` (registro em log por padrão; FCM por `.env`). O aplicativo: entrar, token no cofre, biometria para reabrir, troca de papel sem sair; locatário com próxima cobrança, Pix copia e cola, boleto, histórico, recibos com compartilhamento do PDF, contrato e assinatura; locador com o mês (entrou e falta), atrasos, contratos, assinatura e lista de chamados; tema claro e escuro; link `rentclause://`; sem internet, o que já carregou, com a data. Telas em elementos nativos, com barra, abas e volta de cada sistema; nenhuma tela é página da web numa moldura.
- **Testes que não podem faltar:** cada tela com `Native::test` e a resposta de `docs/api/examples/`; token ausente leva à entrada, token revogado sai e apaga o cofre; biometria negada não abre; sem rede mostra o cache com a data e não apaga o que tinha; controle sem rótulo acessível reprova; `tests/Integration` sobe o servidor real na porta 4765 e faz o critério principal pela API com as telas do aplicativo no papel de locatário e depois no de locador; a notificação de pagamento chega ao servidor substituto na porta 4763, uma vez por aparelho.
- **Prova:** `HEAVY composer check && (cd mobile && HEAVY composer check && php artisan native:validate && HEAVY composer integration)`
- **Critérios:** 41, 42, 43 e 44 (sem câmera, vistoria e saída), 45, 46 (cache), 47.

### T7: aplicativo com câmera, vistoria sem internet, lojas e CI

- **Papel, modelo, effort:** dev-back, opus, high. **Depende de:** T6.
- **Arquivos:** os do par T7 ∥ T8; `mobile/app/NativeComponents/**` (chamado, vistoria, saída, avisos), `mobile/app/Offline/UploadQueue.php`, `mobile/e2e/*.yaml` (Maestro), `mobile/store/**` (ícone e tela de abertura em SVG e os tamanhos gerados, textos das lojas em português); `docs/store/{publishing,privacy-policy}.md`; `.github/workflows/mobile-android.yml` (Linux: APK, AAB, emulador em telefone pequeno, grande e tablet), `.github/workflows/mobile-ios.yml` (macOS: simulador nos três tamanhos e compilação de Release sem assinatura, pela receita do repositório do NativePHP); `tools/media/app-icons.mjs`, `tools/check-workflows.mjs`.
- **Resultado:** chamado com foto da câmera; vistoria feita no imóvel com fotos por cômodo, guardadas na fila e enviadas quando a rede volta, sem perder nem duplicar; pedido de saída; aviso de pagamento recebido para o locador e de cobrança para o locatário, com o registro do aparelho. Ícone, tela de abertura, textos das lojas, política de privacidade e guia de publicação com o que só o dono faz (contas, chaves, envio, iPhone físico, credenciais de notificação). Os fluxos do CI compilam, instalam, sobem o servidor real no executor e fazem o caminho principal nos dois sentidos (locatário no aplicativo e locador na web pelo Playwright, e ao contrário), guardando APK, AAB e as capturas como artefatos. A chave do APK de teste é gerada no CI e não serve para loja. Os fluxos só rodam por `workflow_dispatch` e em push que toque `mobile/**`, com cancelamento do anterior.
- **Testes que não podem faltar:** fila com a rede caindo no meio do envio, reenvio depois de o servidor ter gravado e a resposta ter se perdido (uma foto só), aplicativo fechado com fila cheia (nada se perde), foto recusada pelo servidor sai da fila com o motivo; câmera negada mostra o caminho para liberar; `tools/check-workflows.mjs` confere que cada fluxo é YAML válido, que cada ação está fixada por commit e que todo script chamado existe.
- **Prova:** `(cd mobile && HEAVY composer check && php artisan native:validate && HEAVY composer integration) && node tools/check-workflows.mjs`. O critério 48 fica "não provado" em `docs/decisions/T7.md` até o CI rodar; nenhuma captura de loja é inventada.
- **Critérios:** 43, 44, 46 (fila), 48 (escrito, não provado).

### T8: jornadas, repositório, CI e página

- **Papel, modelo, effort:** tester, sonnet, high. **Depende de:** T6.
- **Arquivos:** os do par T7 ∥ T8; `tests/e2e/{journey,accessibility,security,site}.spec.ts`; `tests/Feature/Security/**`; `CONTRIBUTING.md`, `CODE_OF_CONDUCT.md`, `SECURITY.md`, `NOTICE` (Fraunces OFL, ícones, dompdf LGPL, NativePHP MIT), `.github/ISSUE_TEMPLATE/**`, `.github/pull_request_template.md`, `.github/workflows/ci.yml` (estilo, análise, testes em SQLite, PostgreSQL 18 e MySQL 8.4 com a corrida nos dois últimos, teste de navegador, e `composer check` de `mobile/`), `.github/workflows/pages.yml` (`upload-pages-artifact` e `deploy-pages` em jobs separados, com `needs`); `site/**` (HTML e CSS sem build, fonte dentro).
- **Resultado:** a jornada do critério 3 num teste de navegador com dois contextos: atraso com multa e juros, reajuste aos 12 meses e saída antes do prazo com acerto final, usando o relógio de teste. Toda tela na matriz do critério 39. Ataques: aviso forjado, arquivo malicioso, número trocado na URL, valor adulterado, força bruta no login e na API. Quem nunca viu o projeto segue o README e usa a v1. O README diz logo no início o que é simulado, o que foi provado só com respostas gravadas (Asaas), que o aplicativo ainda não foi compilado nem rodou em aparelho até o CI passar, que a assinatura é eletrônica simples e que o modelo de contrato precisa de advogado. `docs/owner-runbook.md` traz, passo a passo, o que só o dono faz: publicar, conferir os minutos do CI (o macOS gasta mais em repositório privado), teste com conta do Asaas, contas e chaves das lojas, notificação em aparelho. A página mostra o contrato com a linha do tempo se preenchendo na primeira dobra e não mostra obra.
- **Prova:** `HEAVY composer check && HEAVY composer race && BUILD npm run e2e && sh tools/check-release.sh` (arquivos obrigatórios, nenhum caminho pessoal em arquivo versionado, nenhum nome em português no código, os fluxos do CI só chamam scripts que existem, `site/` sem link quebrado).
- **Critérios:** 3, 35, 38, 39, 49, 50, 51.

### T9: QA com prints e vídeo reais

- **Papel, modelo, effort:** qa, sonnet, high. **Depende de:** T7, T8.
- **Arquivos:** `docs/validacao.md`, `docs/evidence/**`, `site/media/**`, `tools/media/record.mjs`. O vídeo sai do `recordVideo` do Playwright; a conversão para MP4 usa o `ffmpeg` que já existe nesta máquina, e sem ele fica o WebM.
- **Resultado:** clone limpo numa pasta temporária, instalação só pelo README, os 51 critérios conferidos um a um com comando e saída. Prints novos em 375, 768 e 1440 px, nos dois temas, e um vídeo com os dois navegadores lado a lado fazendo o critério principal, gravados do produto rodando e colocados em `site/`. Do aplicativo: os testes e a integração rodados aqui; APK, AAB, emulador e simulador só se o CI já tiver rodado (`gh run list`), senão "não provado", sem imagem inventada. O que falhar fica escrito como está. Não conserta código.
- **Prova:** `docs/validacao.md` com os 51 critérios marcados como passou, falhou ou não provado, cada um com evidência; `SCREEN node tools/media/record.mjs` gera `site/media/thread.mp4` (ou `.webm`) com mais de 20 s e os prints; `BUILD npm run e2e -- site` passa com a mídia nova.
- **Critérios:** todos.

## Cenários que o pedido não cita e o plano cobre

| Cenário | Onde |
|---|---|
| `lockForUpdate()` não trava no SQLite e o teste local passaria sem provar nada | T1, restrição única, `UPDATE` condicional e contraprova |
| Teste de corrida dentro de transação ou em `:memory:` não disputa nada | T1, banco em arquivo; T3, PostgreSQL |
| O provedor falha na releitura e o reenvio do aviso seria descartado como repetido | T1, `processed_at` |
| O Asaas não assina o aviso com HMAC | T3, token no cabeçalho e releitura do pagamento; o corpo nunca é a fonte |
| O provedor calcula multa e juros por conta própria e pode diferir em centavos | T3, vale o valor pago lido do provedor; a diferença aparece como parcial ou excedente |
| Recibo numerado com dois pagamentos ao mesmo tempo | T3, contador por locador com `UPDATE` condicional |
| Servidor em UTC marca atraso às 21h de Brasília | T1, `BusinessClock`; T3, teste das 23h50 |
| Reajuste, atraso e fim de prazo não cabem num teste de navegador sem viajar no tempo | T1, relógio de teste só em ambiente local e de teste |
| E-mail fora do ar no momento da baixa | T3, caixa de saída, sem fila |
| A Lei 14.063/2020 não vale entre particulares | T5, cláusula de aceite da assinatura (MP 2.200-2/2001, art. 10, § 2º) |
| Reajuste mínimo anual não está na Lei do Inquilinato | T5, Lei 10.192/2001, art. 2º, § 1º |
| Duas garantias por descuido de quem programa | T1, uma coluna só |
| Apagar a conta apagaria recibo que a lei manda guardar | T4, anonimiza a pessoa, guarda o documento |
| Foto de vistoria enviada duas vezes porque a resposta se perdeu | T4, `client_uuid` única; T7, fila |
| Aplicativo escrito sem nunca ter sido compilado | T6, testes das telas e integração aqui; T7, CI; critério 48 honesto |
| Exemplo da API envelhece e o aplicativo quebra em silêncio | T1 e T6, os mesmos arquivos de exemplo nos testes dos dois lados |
| NativePHP 4 tem cinco meses e a biblioteca de interface está em 0.x | T6, aplicativo fino, versões travadas; saída registrada em `docs/arquitetura.md` (decisão 2) |
