# Validação

Cada critério de [objetivo.md](objetivo.md), com a prova. **Passou** quer dizer que um comando ou teste rodou e confirmou. **Não provado** quer dizer que ninguém executou aquilo, mesmo que o código exista.

Os números 42 a 48 eram do aplicativo de celular, que saiu do projeto.

## Como repetir

| Prova | Comando | Resultado |
|---|---|---|
| Estilo, tipos e testes, em SQLite | `composer check` | Pint certo, Larastan `[OK] No errors`, `500 passed (5675 assertions)` |
| Processos simultâneos, em SQLite | `composer race` | `12 passed (38 assertions)` |
| A mesma suíte e a corrida em PostgreSQL 18 e MySQL 8.4 | jobs `databases` do CI | PostgreSQL: `500 passed (5608 assertions)` e `12 passed`. MySQL: `500 passed (5639 assertions)` e `12 passed` |
| Telas em Chromium, Firefox e WebKit | jobs `e2e` do CI | `141 passed` em cada motor. No Chromium, mais 106 testes de foto e a gravação do vídeo |
| Instalação só pelo README | clone limpo, `composer setup`, `composer serve` | No commit `6d10327`, saída 0. Sete contas de exemplo entraram por `curl`, com resposta 200 |

O CI é o fluxo `web`, corrida [51933338735](https://github.com/edsuuu/rentclause/actions/runs/51933338735), na `main`, commit `7bc5269`. Os números de teste desta tabela são dela. Os nomes de teste abaixo se acham com `vendor/bin/pest --filter="<nome>"`, e os de navegador estão em `tests/e2e/`.

## Fio principal

| Nº | Resultado | Prova |
|---|---|---|
| 1 | Passou | Clone do GitHub em pasta temporária, só com os comandos do README. `composer setup` terminou com saída 0, e as contas de exemplo entraram por `curl`. A primeira tentativa falhou e pegou um defeito: veja [Defeitos](#defeitos-achados-nesta-etapa) |
| 2 | Passou | `thread.spec.ts`, "do contrato assinado ao recibo, com o locador e o locatário em dois navegadores", nos três motores. O painel consulta a cada 5 segundos, e o teste confere que a página é a mesma. O caminho começa pelo convite aceito. Vídeo de 31 segundos em `site/media/thread.mp4`, e quadros dele em `docs/evidence/thread/` |
| 3 | Passou | `journey.spec.ts`, nos três motores, e `tests/Feature/Journey`, nos três bancos: R$ 1.893,16 com dez dias de atraso, R$ 1.939,36 depois do reajuste, R$ 3.196,11 de multa de saída |

## Imóvel, convite e administrador

| Nº | Resultado | Prova |
|---|---|---|
| 4 | Passou | `PropertiesTest`: "a foto é regravada em JPEG", "foto falsa, de 20 MB e SVG são recusadas". No navegador, "arquivo que não é foto é recusado, mesmo com nome de foto" |
| 5 | Passou | `InvitationsTest`: vencido, usado, cancelado, de outro e-mail e no último minuto dos sete dias; "convidar de novo manda outro link quando o anterior venceu ou não saiu, e só nesses casos". No navegador, "o link do convite não chega ao locador em nenhuma resposta" lê todo o tráfego do locador. "com ou sem conta naquele e-mail, o locador recebe a mesma resposta, sem nome nem CPF antes do aceite" e "o rascunho não troca de locatário, tenha ou não conta o outro e-mail" falham com o código antigo |
| 6 | Passou | `ManagersTest` e `AccessMatrixTest`. No navegador, "o locador convida, a pessoa aceita, vê só o que pode e perde o acesso" |

## Contrato

| Nº | Resultado | Prova |
|---|---|---|
| 7 | Passou | `VersionsTest`, "o PDF sai com os mesmos bytes nas duas vezes e com o texto da prévia" |
| 8 | Passou | `LeaseTest`, "versão enviada trava, ganha hash e recusa edição pelo serviço"; `VersionsTest`, versão cancelada e recusada, e dois contratos em período que se cruza. A corrida repete com 20 processos |
| 9 | Passou | `LeaseTest` e `GuarantorTest`: assinatura, e-mail não confirmado, senha errada, cônjuge do fiador. `AttacksTest`, "o locador não assina pelo locatário, nem sabendo a senha dele". `LeaseScreensTest`, "quem leu uma versão não assina a que o locador enviou depois" e o mesmo para o aditivo. No navegador, o fluxo do fiador troca o aluguel com a página do locatário aberta |
| 10 | Passou | `VersionsTest`, "contracts:verify passa no contrato são e acusa arquivo, conteúdo e assinatura trocados". No clone limpo, `contracts:verify 1` respondeu "5 conferências, todas certas" |
| 11 | Passou | `VersionsTest`, "aditivo é versão nova assinada, renova o prazo e não altera o hash do original" |
| 12 | Passou | `LeaseRulesTest`, com o artigo em cada recusa, e "nenhum texto promete validade garantida". **As regras não foram conferidas por um advogado** |

## Dinheiro

| Nº | Resultado | Prova |
|---|---|---|
| 13 | Passou | `SchemaTest`, "coluna de dinheiro é inteira"; `AttacksTest`, "valor mandado pelo navegador é ignorado" |
| 14 | Passou | `GenerateChargesTest`, "gerar de novo não cobra duas vezes"; `RaceTest`, "20 gerações ao mesmo tempo". A contraprova sem a chave única duplica |
| 15 | Passou | `GenerateChargesTest`, "os itens somam o total, com o desconto negativo" |
| 16 | Passou | `GenerateChargesTest`, `DomainTest` e `BusinessClockTest`: dia 31, fevereiro, sexto dia útil, 23h50 em Brasília, mês proporcional |
| 17 | Passou | `AmountDueTest`, "reajuste no dia 15 não muda a competência gerada, só a seguinte" |
| 18 | Passou | `AmountDueTest`, "o valor do dia é o mesmo no serviço, na API e no provedor simulado" |
| 19 | Passou | `SettlementTest`, "parcial em três pagamentos fecha no centavo" e "o parcial emitido pelo locador substitui a emissão ativa" |
| 20 | Passou | `PaymentTest`, assinatura errada, aviso vencido e releitura que falha; `RaceTest`, "40 avisos do mesmo pagamento deixam 1 baixa e 1 recibo" |
| 21 | Passou | `RefundTest`; `RaceTest`, "20 estornos parciais ao mesmo tempo não passam do pago"; `EndTest`, "devolver por inteiro um mês posterior às chaves cancela a cobrança; o mês das chaves reabre" |
| 22 | Passou | `SettlementTest`, "baixa manual guarda motivo, autor e hora" |
| 23 | Passou | `ScreensTest`, "o recibo em PDF abre nas duas áreas"; `RaceTest`, "20 pagamentos ao mesmo tempo, do mesmo locador, dão recibos de 1 a 20" |
| 24 | Passou | `DomainTest`, CRC16 contra exemplos conhecidos e a linha digitável; `RaceTest`, "20 aberturas da cobrança deixam uma emissão". O QR foi visto na foto, e não lido por um aplicativo de banco |
| 25 | **Passou só com respostas montadas. Conta real: não provado** | `AsaasTest`, 12 testes com respostas montadas a partir da documentação. Nenhum pedido chegou ao Asaas, nem ao ambiente de testes dele. O passo a passo está em [owner-runbook.md](owner-runbook.md) |
| 26 | Passou | `NoticesTest`; `RaceTest`, "20 agendadores ao mesmo tempo enviam cada aviso uma vez". Os e-mails foram para arquivo: **envio por um servidor de e-mail de verdade não foi provado** |
| 27 | Passou | `ReconcileTest`, "aviso derrubado: a conciliação acha o pagamento" |
| 28 | Passou | `InvariantsTest`, "depois de uma carga aleatória, as contas fecham" |

## Reajuste, renovação e encerramento

| Nº | Resultado | Prova |
|---|---|---|
| 29 | Passou | `AdjustmentTest`: 11 meses e 29 dias, 12 meses, aviso 30 dias antes, índice negativo. `AreasTest`, "o painel lista o fim do prazo e o reajuste que chegam em 30 dias, só dos contratos da pessoa" |
| 30 | Passou | `VersionsTest`, aditivo de prazo, e "contrato que passou do prazo continua ocupando o imóvel"; `LeaseRulesTest`, prazo indeterminado |
| 31 | Passou | `EndTest`. No navegador, "o locador encerra e as cobranças param, sem o locatário entrar no sistema" |
| 32 | Passou | `EndTest` e a jornada: o acerto de R$ 2.483,82 soma os seis itens na tela dos dois lados |

## Vistoria e chamados

| Nº | Resultado | Prova |
|---|---|---|
| 33 | Passou | `InspectionTest`. No navegador, "os dois montam, aceitam e a vistoria trava" e "na saída, a foto da entrada fica à esquerda da foto de agora" |
| 34 | Passou | `MaintenanceTest`. No navegador, "o chamado vai e volta entre quem mora e quem administra" |

## Isolamento, LGPD e segurança

| Nº | Resultado | Prova |
|---|---|---|
| 35 | Passou | `AccessMatrixTest`, "toda rota da aplicação está na matriz": rota nova sem linha na matriz reprova. No navegador, "trocar o número na URL dá 404" |
| 36 | Passou | `RecordsTest`, "cada foto e documento aberto fica registrado" e "a URL direta de um arquivo guardado não existe" |
| 37 | Passou | `AccountTest`. No navegador, "baixa os próprios dados e apaga a conta". Nada apaga sozinho o contrato depois dos cinco anos, e a tela diz "pelo menos" |
| 38 | Passou | `AttacksTest`, `RecordsTest` ("nenhum CPF, e-mail nem chave aparece inteiro no log") e `ScreensTest` ("as páginas levam a CSP sem unsafe"). Todo teste de navegador reprova com violação de CSP |

## Telas da web

| Nº | Resultado | Prova |
|---|---|---|
| 39 | Passou | `ScreenMatrix`, em toda tela de `tests/e2e/media/groups/`, nos três motores, seis larguras e dois temas, com e sem movimento: rolagem lateral, texto maior que a caixa, alvo menor que 44 px, texto miúdo, teclado, foco e axe AA. Leitor de tela de verdade: **não provado** |
| 40 | Passou | `AreasTest`, "a linha do tempo carimba o mês quando o aviso do pagamento chega"; `landlord.spec.ts`, "o mês recebe o carimbo sozinho". Fotos olhadas em `docs/evidence/design/` |

## API

| Nº | Resultado | Prova |
|---|---|---|
| 41 | Passou | `ExamplesTest`, "os exemplos da API são as respostas de verdade" e "token revogado responde 401"; `ArchitectureTest` |

## Repositório e página

| Nº | Resultado | Prova |
|---|---|---|
| 49 | Passou | `RepositoryTest`, "os arquivos de um repositório público existem", e o CI |
| 50 | Passou | `site.spec.ts`, nos três motores, e `RepositoryTest`. `pages.yml` passou na corrida [51930962312](https://github.com/edsuuu/rentclause/actions/runs/51930962312), e <https://edsuuu.github.io/rentclause/> responde 200 com o mesmo HTML da `main` |
| 51 | Passou | `RepositoryTest`, "nenhum arquivo versionado tem caminho pessoal, e-mail de verdade ou segredo". No histórico inteiro: `git log --all -p \| grep -cE '/(Users\|home)/[a-z]'` dá 0, a busca por formatos de chave dá 0, e os e-mails são de exemplo, do GitHub ou dos autores de pacotes no `composer.lock` |

## Defeitos achados nesta etapa

| O que a prova pegou | Correção |
|---|---|
| `composer setup` e `composer serve` falhavam em instalação nova, com `@php: command not found` | O Composer só troca `@php` no começo da linha. `RepositoryTest` agora reprova o caso |
| Trocar de e-mail a cada tentativa escapava do limite de login | Limite também por IP |
| Endereço forjado no pedido virava link no e-mail de senha | Em produção, só o endereço configurado é aceito |
| Atrás de um proxy, a assinatura gravaria o IP do proxy | `TRUSTED_PROXIES` |
| Quem soubesse o e-mail de alguém com conta lia o nome e o CPF dela num rascunho, sem aceite | Todo locatário entra por convite, e o rascunho só nasce no aceite |
| Na vistoria de saída, a foto da entrada saía menor que a da saída | Colunas iguais. O teste mede as duas em quatro larguras |
| Em Conta, a 320 px, o e-mail quebrava no meio da palavra | Toda ficha de dados empilha em tela estreita |
| Em Vistorias, a 320 px, o botão virava uma letra por linha | Rótulo em cima e valor embaixo em tela estreita |
| No painel, a 320 px, a dobra do papel cobria o fim da primeira linha | A linha quebra antes da dobra |
| Em PostgreSQL e MySQL, o teste dos exemplos da API comparava o número do registro | O teste ignora o número. A API não mudou |
| Quem estava com o contrato aberto assinava o texto que o locador enviou depois, sem ter lido | A tela guarda o hash do texto mostrado, e a assinatura é recusada se ele mudou |
| O envio do contrato, o cancelamento, a recusa, o envio do acerto e o aviso de saída tinham o mesmo defeito | A mesma conferência, com aviso e o texto novo na tela |
| Convidar de novo depois do vencimento não mandava nada | Sai outro link quando o anterior venceu ou não foi entregue |
| Devolver um mês posterior à entrega das chaves reabria a cobrança | A cobrança termina cancelada, com o motivo |
| O README prometia aviso de fim de prazo, que não existia | O painel mostra o fim do prazo e o reajuste 30 dias antes. Por e-mail vai só o do reajuste |

## O que ninguém provou

- **Asaas com conta de verdade**, nem no ambiente de testes dele.
- **E-mail saindo por um servidor SMTP.**
- **Página publicada, aberta num navegador pelo endereço público.** Ela responde, mas os testes abrem os arquivos do repositório.
- **Revisão de advogado** no modelo de contrato, no aviso de privacidade e nas regras.
- **Instalação em Windows ou Linux por uma pessoa.** O clone limpo foi feito num macOS; no Linux, só o CI.
- **Uso com leitor de tela, e em aparelho de verdade.** As telas foram abertas em navegadores automáticos.
