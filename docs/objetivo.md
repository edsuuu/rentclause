# rentclause: objetivo

Aluguel de imóvel residencial do contrato ao recibo, com uma área para o locador, outra para o locatário e um aplicativo para Android e iOS com a mesma conta.

O pedido do dono está em `../programa/pedidos/rentclause.md` e vale mais que este documento.

## Para quem é

- **Locador:** pessoa que aluga um ou mais imóveis próprios, sem imobiliária. Quer saber quem pagou, quem deve, quanto entra no mês e o que vence. Pode chamar um administrador com permissão limitada.
- **Locatário** (na tela, "inquilino" onde a linguagem for mais leve): quer saber quanto pagar e quando, pagar pelo celular, guardar recibo e contrato e pedir conserto.
- **Fiador:** entra só para ler e assinar o contrato em que é a garantia.
- **Quem instala:** uma pessoa que nunca viu o projeto, seguindo o README.

"Contratante" e "contratado" não aparecem em lugar nenhum.

## O que a pessoa consegue

O caminho inteiro, na web e no aplicativo: cadastrar o imóvel, convidar o locatário, montar o contrato, assinar, cobrar todo mês, receber, dar recibo, reajustar, renovar ou encerrar.

O sistema não guarda dinheiro de ninguém: a cobrança é criada na conta do locador no provedor de pagamento, e o dinheiro vai do locatário direto para lá.

## Critérios de aceite

Cada um se confere com sim ou não. O comando ou a evidência vai para `docs/validacao.md`.

### Fio principal

1. Num clone limpo, os comandos do README sobem o sistema com dados de exemplo fictícios, e o locador e o locatário de exemplo entram.
2. **Critério principal.** Com dois navegadores, um em cada área: o locador cria o contrato, os dois assinam, a cobrança do mês nasce, o locatário paga pelo simulado, a baixa aparece no painel do locador sem recarregar (em até 10 s) e o recibo abre nas duas áreas. Teste de navegador `thread`.
3. O mesmo caminho com atraso (multa e juros), com reajuste e com saída antes do prazo. Teste de navegador `journey`.

### Imóvel, convite e administrador

4. O locador cadastra vários imóveis, com endereço e fotos. Foto falsa, grande demais ou SVG é recusada; a aceita é regravada.
5. O convite ao locatário e ao fiador vai só para o e-mail do convidado, por link com validade de 7 dias e uso único. O link não aparece em nenhuma tela nem resposta para o locador. Quem aceita cria a conta ou entra na que já tem, e a conta tem de ser a do e-mail convidado: abrir o link confirma esse e-mail. Link vencido, usado ou de outro e-mail é recusado.
6. O locador chama um administrador e escolhe o que ele pode: ver o financeiro, cuidar de chamados, cuidar de contratos. Fora da permissão, a resposta é 404. O locador revoga quando quiser.

### Contrato

7. O contrato sai de um modelo com cláusulas e campos: partes, imóvel, prazo, valor, vencimento, garantia, índice e multa. A prévia mostra o mesmo texto que vai para o PDF.
8. Enviado para assinatura, o contrato trava: toda tentativa de mudar a versão enviada é recusada, pela tela e pelo serviço. O SHA-256 do conteúdo travado aparece na tela e no PDF. Enquanto faltar assinatura, o locador pode cancelar o envio, e o locatário ou o fiador pode recusar, com motivo. A versão cancelada ou recusada fica guardada e não aceita mais assinatura. Enviar ou ativar um contrato é recusado quando o mesmo imóvel já tem outro aguardando assinatura ou ativo no mesmo período.
9. Locador, locatário e fiador (quando a garantia é fiança) assinam com a própria conta, de e-mail confirmado, repetindo a senha e marcando o aceite. Conta sem e-mail confirmado não assina. Fica gravado: nome, CPF, e-mail e a data em que foi confirmado, IP, navegador ou aparelho, data e hora (UTC e Brasília) e o hash do que foi assinado. O contrato só fica ativo com todas as assinaturas. O modelo traz a cláusula em que as partes admitem essa forma de assinatura como válida, que é o que a sustenta entre particulares (MP 2.200-2/2001, art. 10, § 2º). A tela de assinatura e o README dizem o que ela é (eletrônica simples: registra a conta, o e-mail confirmado e o aparelho de quem assinou, e guarda a trilha) e o que não é (não confere documento de identidade, e não é assinatura com certificado ICP-Brasil, que tem presunção legal de veracidade). Fiador casado: o sistema pergunta o estado civil e o regime de bens. Fora da separação absoluta, avisa citando o Código Civil, art. 1.647, III, e o locador escolhe entre convidar o cônjuge para assinar a autorização ou seguir com a falta dela escrita no contrato.
10. O PDF final traz o hash, a data, a hora e a trilha de quem assinou. O arquivo é gravado uma vez, com o SHA-256 dele; baixar duas vezes devolve os mesmos bytes, e `php artisan contracts:verify <id>` confere conteúdo, assinaturas e arquivo.
11. Mudança depois de assinado só existe como aditivo: versão nova, com assinaturas próprias. O original continua com o mesmo hash.
12. O sistema recusa, citando o artigo, a cláusula contrária à lei:
    - segunda garantia no mesmo contrato (Lei 8.245/1991, art. 37, parágrafo único);
    - caução em dinheiro acima de três aluguéis (art. 38, § 2º);
    - cobrança antecipada, isto é, vencimento dentro do próprio mês de uso, em contrato com garantia (arts. 20 e 43, III); sem garantia é aceita, e o vencimento nunca cai antes do sexto dia útil do mês (art. 42);
    - retomada do imóvel pelo locador durante o prazo do contrato (art. 4º);
    - reajuste com menos de 12 meses do início ou do último reajuste (Lei 10.192/2001, art. 2º, § 1º);
    - aluguel em moeda estrangeira ou atrelado ao salário mínimo: a opção não existe (art. 17).

    O modelo traz o aviso de que precisa de revisão de advogado. Um teste procura "validade garantida" e expressões parecidas em telas, PDF e README, e reprova se achar.

### Dinheiro

13. Todo valor é inteiro, em centavos, em coluna terminada em `_cents`. Um teste lê o esquema e reprova coluna de dinheiro que não seja inteira. Valor que vem do navegador ou do aplicativo é ignorado: o servidor recalcula.
14. A cobrança do mês nasce sozinha pelo agendador. Rodar a geração duas vezes, ou em 20 processos ao mesmo tempo, deixa uma cobrança por contrato e competência.
15. Aluguel, condomínio, IPTU e desconto são itens separados, e o total é a soma deles.
16. Vencimento. A competência é o mês de uso. Com garantia, vence no dia combinado do mês seguinte: competência de janeiro com dia 5 vence em 5 de fevereiro. Sem garantia, o locador pode escolher o vencimento no próprio mês (critério 12). O contrato guarda essa escolha em campo próprio, e a tela, o aviso e o recibo dizem a que mês a cobrança se refere e quando vence. Contrato que começa no meio do mês gera a primeira cobrança com o valor vigente no início do contrato. Dia 31 vira o último dia do mês; fevereiro com 28 e com 29 dias; "hoje" é o dia em Brasília (pagar às 23h50 de Brasília no dia do vencimento não é atraso, com o relógio do teste em UTC); primeiro e último mês proporcionais aos dias.
17. Troca de valor no meio do mês: a competência já gerada não muda, e a seguinte usa o valor novo.
18. Em atraso, multa e juros seguem o contrato, com juros por dia, mostrados em linhas separadas. O valor do dia é o mesmo na web, na API e no provedor simulado.
19. Pagamento parcial abate juros, multa e principal, nessa ordem (Código Civil, art. 354). O saldo continua em aberto e sai recibo do que foi pago. Pelo provedor, o parcial nasce do locador: ele emite a cobrança de parte do valor, que substitui a emissão ativa.
20. Aviso de pagamento: com assinatura errada ou vencida é recusado; repetido em 40 processos, atrasado ou fora de ordem, termina em uma baixa e um recibo; se a releitura no provedor falha, a resposta é 5xx e o reenvio conclui.
21. Estorno total e parcial: o recibo fica marcado como estornado, nunca é apagado, e a cobrança volta a ficar em aberto pelo valor estornado.
22. Baixa manual exige motivo e grava autor, data e hora.
23. O recibo é discriminado por item (art. 22, VI), numerado em sequência por locador, sem buraco nem repetição mesmo com pagamentos simultâneos, e abre em PDF nas duas áreas.
24. A cobrança mostra Pix copia e cola (código com CRC16 válido) e QR, ou boleto com linha digitável. No simulado, tela, PDF e código trazem a palavra "simulado". Cada cobrança tem no máximo uma emissão ativa no provedor: abrir a cobrança em dois aparelhos ao mesmo tempo, ou tentar de novo depois de uma falha, mostra o mesmo Pix e o mesmo boleto.
25. O provedor real (Asaas) liga por `.env`: cria a emissão no valor do dia, sem multa nem juros do provedor (quem calcula é o sistema, uma vez só), traz o QR do Pix e a linha digitável, recebe o aviso com o token e relê o pagamento. Depois de um timeout, consulta pela referência externa antes de criar de novo. Baixa manual, parcial, emissão vencida e encerramento cancelam a emissão no provedor. Testado com respostas gravadas, em `127.0.0.1`. A chave é de cada locador e fica cifrada no banco. Nenhuma tabela guarda saldo.
26. Régua de avisos por e-mail: 5 dias antes, no dia, 1 e 7 dias depois do vencimento, e pagamento recebido. Cada aviso sai uma vez, por chave própria: três pagamentos parciais da mesma cobrança geram três avisos de pagamento recebido. Falha no envio não desfaz a baixa e o aviso é reenviado.
27. `php artisan payments:reconcile` acha o pagamento cujo aviso se perdeu.
28. Depois de uma carga aleatória de cobranças, pagamentos, parciais, estornos e baixas manuais: pago de cada cobrança = baixas − estornos; nenhum recibo repetido; nenhuma cobrança com mais de uma emissão ativa; o valor abatido de uma cobrança nunca passa do devido. O que entrar além disso (um segundo Pix pago, por exemplo) não vira saldo: fica como excedente a devolver, visível para o locador.

### Reajuste, renovação e encerramento

29. Reajuste: aviso ao locador 30 dias antes do aniversário; o locador informa o percentual acumulado do índice do contrato; o sistema calcula o valor novo, grava o termo e avisa o locatário. A cobrança seguinte sai no valor novo.
30. Renovação por aditivo de prazo. Sem ação no fim do prazo, o contrato passa a prazo indeterminado e continua cobrando (arts. 46, § 1º, e 47), até uma das partes encerrar (critério 31).
31. Encerramento, por qualquer das partes.
    - **Pedido de saída do locatário** antes do prazo: a multa é proporcional ao tempo que falta (art. 4º); transferência pelo empregador, com aviso de 30 dias, dispensa a multa (art. 4º, parágrafo único); em prazo indeterminado vale o aviso de 30 dias, e sem ele o locador pode cobrar um mês de aluguel e encargos (art. 6º e parágrafo único).
    - **Encerramento registrado pelo locador** (ou pelo administrador que cuida de contratos), mesmo que o locatário nunca abra o sistema: ele informa a data da entrega das chaves e o motivo: fim do prazo, comum acordo (art. 9º, I), retomada ou desocupação. Retomada durante o prazo é recusada citando o art. 4º. Depois do prazo, a tela mostra as regras dos arts. 46, § 2º, e 47, e o locador declara em qual se apoia. Sem chaves entregues (abandono), ele registra a data em que retomou a posse, e a tela avisa que isso pode depender de ação de despejo (art. 66).
    - A partir da data registrada não nasce cobrança, as cobranças de competências posteriores são canceladas com a emissão delas, a régua para e o locatário é avisado. O encerramento não espera o acerto.
32. Acerto final: cobranças em aberto, mês proporcional até a entrega das chaves, multa de saída, reparos da vistoria de saída, menos a caução com o valor corrigido que o locador informa (o rendimento da poupança é do locatário, art. 38, § 2º). O locatário aceita ou contesta; enquanto não responde, o acerto aparece como "não aceito", com registro, e o contrato fica encerrado do mesmo jeito. Contrato encerrado não gera cobrança.

### Vistoria e chamados

33. Vistoria de entrada e de saída com fotos por cômodo. Aceita pelas duas partes, trava. As duas aparecem lado a lado, cômodo a cômodo.
34. Chamado de manutenção com foto, estado (aberto, em andamento, resolvido) e conversa. Locador ou administrador responde.

### Isolamento, LGPD e segurança

35. Matriz de acesso: cada rota da web e da API contra locador dono, outro locador, locatário do contrato, outro locatário, fiador, administrador com e sem a permissão e visitante. Só o permitido responde; trocar o número na URL dá 404.
36. Documento e foto ficam em disco privado, sem URL pública. O acesso passa por rota com política e fica registrado: quem, quando e o quê.
37. Consentimento gravado com a versão do texto. A pessoa exporta os próprios dados. Apagar a conta é bloqueado com contrato ativo; depois, o sistema anonimiza o que pode e guarda contratos e recibos pelo prazo configurado (5 anos por padrão), dizendo isso na tela.
38. Limite de tentativas no login e na API, CSP sem `unsafe-inline` nem `unsafe-eval` em `script-src`, upload validado, e nenhum CPF, e-mail ou token inteiro no log.

### Telas da web

39. Toda tela passa no Playwright em Chromium, Firefox e WebKit, a 320, 375, 768, 1024, 1440 e 1920 px, nos temas claro e escuro, com e sem `prefers-reduced-motion`: sem rolagem lateral, texto cortado ou sobreposto, alvo de toque menor que 24 px, imagem quebrada, erro no console ou contraste abaixo de AA.
40. O contrato com a linha do tempo dos meses é a imagem principal do painel do locador, e ela se preenche quando o pagamento entra. A área do locatário abre em quanto pagar e quando. Vazio, carregando, erro, sucesso, texto longo e muitos dados existem em cada tela. Prints em 375, 768 e 1440 px em `docs/evidence/design/`.

### API

41. A API é versionada em `/api/v1` e descrita em `docs/api.md`, com exemplos em `docs/api/examples/` que os testes do servidor e do aplicativo usam. O token é por aparelho, aparece numa lista e pode ser revogado na web e no aplicativo; revogado, responde 401. Um teste de arquitetura reprova controlador da API ou componente Livewire que altere contrato, cobrança ou pagamento fora de `app/Services`.

### Aplicativo

42. Um aplicativo só, em `mobile/`, com a mesma conta da web. Quem é locatário vê a área dele, quem é locador vê a sua, e quem é os dois troca sem sair. Os testes das telas nativas passam neste Mac (`composer check` em `mobile/`).
43. Locatário no aplicativo: quanto e quando pagar, Pix copia e cola, boleto, recibos com compartilhamento do PDF, contrato, assinatura, chamado com foto da câmera, vistoria e pedido de saída.
44. Locador no aplicativo: o que entrou e o que falta no mês, atrasos, contratos, assinatura, chamados, vistoria com fotos feita no imóvel e aviso de pagamento recebido.
45. Próprio de celular: token do aparelho cifrado com a chave que o sistema guarda no cofre (Keychain no iOS, Keystore no Android), ilegível para quem copia os arquivos do aplicativo; biometria para reabrir, com a senha do aparelho como alternativa; link `rentclause://` que abre a tela certa; tema claro e escuro; letra grande; rótulo para leitor de tela em todo controle (`php artisan native:validate` e um teste que falha com controle sem rótulo).
46. Sem internet, o aplicativo mostra o que já carregou, com a data. As fotos da vistoria ficam na fila e sobem depois: enviar três vezes a mesma foto deixa uma só no servidor, e queda no meio do envio não perde nenhuma.
47. Notificação de cobrança e de pagamento recebido: o aparelho se registra e o servidor envia. Provado contra um servidor de teste em `127.0.0.1` e escrito como não provado em aparelho.
48. Pronto para as lojas: o CI gera APK instalável e AAB (Linux) e compila e roda o projeto iOS no simulador (macOS). Ícone, tela de abertura, textos e capturas das lojas (telefone pequeno, grande e tablet), política de privacidade e guia de publicação. O caminho principal é feito pelo aplicativo contra o servidor real, no emulador Android e no simulador iOS: locatário no aplicativo e locador na web, e ao contrário. Os dois fluxos existem desde o começo da T6, com um aplicativo mínimo, para o dono poder rodá-los antes das telas. **Só passa depois que o CI rodar no GitHub; até lá fica como não provado.**

### Repositório e página

49. README em português e `README.en.md` curto, `LICENSE` (MIT), guia de contribuição, código de conduta, política de segurança, modelos de issue e PR, lista de primeiras tarefas e CI: estilo, análise, testes em SQLite, PostgreSQL 18 e MySQL 8.4, e teste de navegador.
50. `site/`, HTML e CSS sem build: o contrato com a linha do tempo na primeira dobra, prints e vídeo gravados do produto rodando, com teste no Playwright. Pages com `upload-pages-artifact` e `deploy-pages` em jobs separados.
51. Nenhum caminho pessoal, segredo, dado real ou e-mail do dono em arquivo, print, vídeo ou commit. Código em inglês, tela em português. `tests/Feature/Release/RepositoryTest.php` confere.

## Fora da v1

- Anúncio e busca de imóvel, análise de crédito, imobiliária com várias equipes e repasse com comissão (pedido do dono).
- Assinatura com certificado ICP-Brasil e conferência de documento de identidade de quem assina. Quem digita o e-mail do convidado é o locador: a trilha prova o controle daquele e-mail, não quem a pessoa é.
- Ação de despejo, cobrança judicial e julgamento do motivo da retomada: o sistema registra o que o locador declara e não substitui advogado nem juiz.
- Feriado estadual e municipal na conta do sexto dia útil: entram os nacionais, e quem instala acrescenta os locais em `config/rentclause.php`.
- União estável do fiador: o aviso do art. 1.647 cobre o casamento.
- Locação comercial e para temporada. A v1 é residencial.
- Busca automática do IGP-M e do IPCA: o locador informa o percentual.
- Cartão de crédito, divisão de pagamento, declaração de imposto (DIMOB, carnê-leão).
- Aviso por WhatsApp ou SMS. Conversa em tempo real: a tela atualiza por consulta periódica.
- Seguro-fiança contratado pelo sistema: a garantia é só registrada.
- Envio às lojas, link universal `https` (precisa de domínio) e notificação em aparelho físico: dependem do dono.

## O que depende de terceiros, dito com franqueza

- **Compilar e rodar o aplicativo.** Este Mac não tem Xcode, Android Studio nem SDK, e o time não faz push. APK, AAB, simulador iOS e emulador Android só rodam no CI do GitHub, depois que o dono publicar ou autorizar o push. Até lá o critério 48 fica como não provado, e pode haver defeito que só aparece no aparelho.
- **Provedor real.** Sem conta do dono no Asaas, a integração é provada só com respostas gravadas.
- **Lojas e notificação.** Contas de desenvolvedor, chaves de assinatura, credenciais de notificação e iPhone físico são do dono.
- **Plugins pagos do NativePHP.** Os plugins oficiais de cofre, biometria e notificação são pagos e proprietários, e não entram. O token usa a cifra do próprio NativePHP, a biometria é um plugin deste projeto (Swift e Kotlin que só o CI compila) e a notificação usa um plugin MIT de terceiro, se passar na revisão. Trocar por um oficial é decisão e compra do dono.
- **Lei.** As regras vieram do texto no site do Planalto, lido em 24/12/2026: Lei 8.245/1991 e Código Civil, arts. 1.647 e 1.649. O modelo de contrato não substitui advogado.
