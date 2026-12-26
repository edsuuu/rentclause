# rentclause: decisões da revisão do plano

O plano foi reprovado em 24/12/2026 com onze pontos. Cada um foi conferido nos três documentos e, quando citava lei ou provedor, na fonte: Lei 8.245/1991 e Código Civil no site do Planalto, e a documentação do Asaas, lidos em 24/12/2026.

Os onze procedem. Nenhum foi rejeitado por inteiro. Abaixo, onde cada um foi corrigido e, depois, as partes das correções sugeridas que não foram adotadas, com o motivo.

Decisão tomada durante uma tarefa continua indo para `docs/decisions/T<n>.md`.

## O que foi corrigido

| # | Ponto | Onde ficou |
|---|---|---|
| 1 | O locador não tinha como encerrar o contrato | Critérios 12, 30, 31 e 32; arquitetura, fluxo "Encerramento" e decisão 16; T1 (`keys_returned_on` respeitado na geração) e T5 (`EndLease`) |
| 2 | Emissão no provedor sem registro e sem trava contra a segunda | Critérios 19, 24, 25 e 28; tabela `payment_requests` e decisão 15; T1 (reserva, reaproveitamento, timeout) e T3 (cancelamento, atraso, parcial, excedente) |
| 3 | Mês do vencimento indefinido, com risco de cobrança antecipada | Critérios 12 e 16; decisão 14; T1 (`billing_mode`, `DueDate` com o modo, `BusinessDays`) |
| 4 | O locador podia assinar pelo locatário | Critérios 5 e 9; decisão 6; T1 (assinatura só com e-mail confirmado) e T2 (convite só por e-mail) |
| 5 | Sem valor vigente no dia 1º quando o contrato começa no meio do mês | Critério 16; fluxo "Cobrança do mês"; teste na T1 |
| 6 | Contrato enviado com erro não tinha saída | Critério 8; fluxo "Contrato"; T5 (`CancelVersion`, `DeclineVersion`, período cruzado) |
| 7 | Chave de `notices` engolia avisos | Critério 26; decisão 9; T3 (`dedupe_key`) e T5 (aviso de reajuste) |
| 8 | Tarefas paralelas disputando arquivos | Plano, regras globais e tabela de donos na seção dos pares |
| 9 | Provas da T6 e da T7 com caminho errado | Plano, as duas provas, agora da raiz |
| 10 | Compilação do aplicativo só atacada no fim | Critério 48; decisão 12; primeiro passo da T6 |
| 11 | Fiador casado | Critério 9; decisão 6; T5. Art. 1.647, III, e art. 1.649 conferidos no Planalto |

## O que não foi adotado das correções sugeridas

**Ponto 2, "principal com `fine` e `interest`".** A revisão pedia uma regra só para o atraso e dava duas opções. Ficou "valor do dia, sem multa nem juros do provedor". Com `fine` e `interest` haveria duas contas: o Asaas aplica juros ao mês, o contrato aqui é ao dia, e todo pagamento em atraso sobraria ou faltaria em centavos. Depois de um pagamento parcial, o provedor não sabe o que já foi abatido de juros e de multa.

**Ponto 2, parcial pelo provedor.** A revisão pedia definir como o parcial sai no Asaas. Ficou: emissão de parte do valor criada pelo locador, e não escolhida pelo locatário. A cobrança do Asaas tem um valor só, e quem decide receber em partes é o credor. Não foi conferido se o Asaas aceita pagamento de valor diferente do emitido: a T3 confere e registra antes de escrever.

**Ponto 3, "até o sexto dia útil".** Adotado como limite mínimo, não máximo: sem garantia, o vencimento no próprio mês nunca cai antes do sexto dia útil. O art. 42 deixa o locador exigir o pagamento até esse dia; exigir antes é o que passa do permitido, e vencer depois só favorece o locatário. Feriado estadual e municipal não entra na conta sozinho: não há fonte única, e quem instala acrescenta na lista. Está em "Fora da v1".

**Ponto 4, código por e-mail a cada assinatura.** A revisão dava duas opções e ficou a primeira: convite só por e-mail e assinatura só com e-mail confirmado. O código repetiria a mesma prova, o controle da caixa de e-mail, com mais uma tela e mais um envio. O que nenhuma das duas resolve fica escrito na tela e no README: o e-mail do convidado é digitado pelo locador, e a assinatura não confere documento de identidade.

**Ponto 6, "avisar".** Entre avisar e recusar dois contratos no mesmo imóvel e período, ficou recusar. Aviso se ignora, e o resultado seriam duas cobranças pelo mesmo imóvel. A conferência é no serviço, sem restrição no banco, e isso está marcado com `ponytail:` na arquitetura.

**Ponto 1, julgar a retomada.** O sistema recusa a retomada durante o prazo (art. 4º), que é uma regra de data. Depois do prazo, mostra os arts. 46, § 2º, e 47 e guarda em qual o locador diz se apoiar, sem decidir se a hipótese vale: isso é de advogado e de juiz. Também não substitui a ação de despejo quando não houve entrega de chaves (art. 66).

**Ponto 11, conferir o estado civil.** O estado civil e o regime são declarados pelo fiador. O sistema não pede certidão. União estável ficou fora.

## O que mudou no tamanho das tarefas

Continuam nove. T1 e T5 passaram de `high` para `xhigh`: a T1 ganhou a emissão única, o modo de vencimento e a confirmação de e-mail; a T5 ganhou o encerramento pelo locador, cancelar e recusar, período cruzado e o cônjuge do fiador. A T6 começa pelos dois fluxos do CI com um aplicativo mínimo.

## Só a web (25/12/2026)

O dono cortou os aplicativos de Android e iOS. O que falta do plano foi redividido em cinco etapas em sequência, e estas decisões valem mais que o texto antigo do plano.

| Decisão | Opções | Escolha e motivo |
|---|---|---|
| O que sai | Manter `mobile/` para depois; tirar tudo | Tirar: T6 (aplicativo), T7, critérios 42 a 48, decisões 1, 2, 11 e 12 da arquitetura, `docs/prototype/`, `devices`, notificação e o `PushSender`. O histórico do git guarda |
| API `/api/v1` que a T1 entregou | Remover; deixar como está; completar | Deixar como está, sem crescer. São 14 rotas com teste e matriz de acesso; remover mexe em teste que passa e ninguém pediu, e completar era só para o aplicativo. Tela de aparelhos não entra. Remover depois é um commit |
| Teste de navegador | Rodar no Mac, como o plano dizia; rodar no GitHub Actions | GitHub Actions, em push para `work/web`, com as fotos como artefato. Navegador no Mac já travou a máquina. `BUILD` e `SCREEN` do plano deixam de existir; os envios são juntados para poupar minutos |
| Corrida em PostgreSQL e MySQL | `tools/pg` com PostgreSQL embutido no Mac; serviço do CI | Serviço do CI. Agora há push, e o binário embutido seria uma dependência a mais numa máquina sem folga. `composer race:pg` e `tools/pg` saem |
| Foto de vistoria repetida | `client_uuid` única; nada | Nada: a chave existia para a fila do aplicativo sem internet. Na web, o botão trava enquanto envia |
| Contraste | Conferir a olho; `@axe-core/playwright` | `@axe-core/playwright`, em versão exata, só no teste. É a única dependência nova |
| Alvo de toque | 24 px do critério 39; 44 px | 44 px em toda tela, 48 px na área do locatário |

## Revisão do código (26/12/2026)

| Decisão | Opções | Escolha e motivo |
|---|---|---|
| Visibilidade do repositório | Privado por enquanto; público | Público, autorizado pelo dono em 26/12/2026 |
| Assinar o texto que a pessoa leu | Conferir o número da versão; conferir o hash | O hash. A tela do contrato guarda o do texto mostrado, travado, e `SignVersion` recusa se a versão enviada é outra. Vale para contrato e aditivo |
| Quando avisar que o texto mudou | Só na recusa da assinatura; em qualquer resposta da tela | Em qualquer uma. Senha errada também redesenha a página com o texto novo, e o segundo clique assinaria sem a pessoa perceber. O aceite se desmarca |
| Enviar, cancelar, recusar e concluir o contrato | Um parâmetro em cada serviço; uma conferência na tela | Uma conferência na tela, em `shownVersion()`. `LockVersion` já grava só se o rascunho é o que recebeu |
| Outros atos que reliam o conteúdo | Só o contrato; todos | O envio do acerto e o aviso de saída tinham o mesmo defeito e agora recusam. Vistoria e resposta ao acerto já conferiam. Reajuste: valor que muda empurra os 12 meses, e a lei recusa. Baixa, estorno e pagamento usam o valor digitado ou o do código. Aceitar convite não assina nada e não mostra valores. Aceitar a administração dá só o que o locador escolheu |
| Assinar pela API | Pedir o hash no corpo; deixar como está | Deixar. O número da versão está no endereço, e versão enviada não muda de texto. A API está congelada |
| Convidar de novo o mesmo e-mail | Reenviar sempre; reenviar se o link não está valendo | Só se venceu ou se o e-mail não saiu. Reenviar sempre mataria um link bom |
| Devolver mês posterior às chaves | Reabrir a cobrança; cancelar | Cancelar quando não sobra dinheiro nela. A paga por inteiro e devolvida em parte continua paga, e o resto volta no acerto. Reabrir cobraria um mês que ninguém usou |
| Mês posterior às chaves pago em parte | Guardar em aberto e excluir de cada tela, da API e do Pix; cancelar no encerramento | Cancelar no encerramento. Cobrança cancelada já não aparece como devida nem aceita pagamento em lugar nenhum, sem regra repetida. O acerto soma o que entrou no mês, cancelado ou não, e o resumo do mês conta esse dinheiro como recebido até a devolução. Cancelar à mão continua exigindo o estorno antes |
| Contrato encerrado antes dessa regra | Migração que cancela as cobranças antigas; nada | Nada. O sistema ainda não tem instalação em uso, então não há contrato encerrado pela regra velha. Num banco de teste, estornar a parte paga cancela a cobrança |
| Página do contrato aberta quando o envio acaba | 404; aviso na lista | Assinar ou recusar leva à lista de contratos com o aviso de que o locador cancelou, ou de que alguém que ia assinar recusou. Nada é gravado. Recarregar a página continua no 404, porque rascunho é só do locador |
| Fim do prazo e reajuste no painel | Aviso novo por e-mail; só no painel | No painel, 30 dias antes, com a conta de `QueueDeadlines`. O e-mail continua só para o reajuste |
| Quando o CI roda | A cada envio de `work/web`; na `main` e em pull request | Na `main` e em pull request, que é por onde entra código num repositório público. O CI não usa segredo e só lê o código. Corrida velha só é cancelada em pull request |
| Quando a página é publicada | Só à mão; quando `site/` muda na `main` | Quando `site/` ou o próprio fluxo muda na `main`, e também à mão |
