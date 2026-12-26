# Primeiras tarefas

Coisas pequenas que faltam de verdade, da mais simples para a mais longa. Abra uma issue dizendo qual você pegou.

1. **Feriados do seu estado.** O sexto dia útil só conta os feriados nacionais. Documente, em `config/rentclause.php`, um exemplo com os do seu estado. Teste junto dos que já existem para vencimento.
2. **Estorno no recibo da API.** A web mostra quanto do recibo foi devolvido, e a API não. Comece por `app/Http/Resources/ReceiptResource.php`. A API está congelada: proponha antes numa issue.
3. **E-mail de chamado.** O locador só vê o chamado novo quando abre o painel. Os outros avisos saem por `app/Services/Notices`, com uma chave para cada um sair uma vez só.
4. **Contratos vencidos na guarda.** Depois de `privacy.retention_years`, nada apaga o contrato e o recibo de quem já saiu. Falta um comando que liste o que venceu e só apague com confirmação.
5. **Registro de abertura de documentos.** `document_accesses` ganha uma linha por abertura e nunca é limpa. Falta apagar o que passou do prazo de guarda.
6. **Administrador por imóvel.** Hoje a permissão vale para todos os imóveis do locador. A anotação está em `app/Services/Managers/ManageManagers.php`.

Os limites que já conhecemos estão marcados no código. Para ver todos:

```sh
grep -rn "ponytail:" app config resources
```

Antes de começar, leia [CONTRIBUTING.md](../CONTRIBUTING.md). O que fica fora de propósito está no fim de [objetivo.md](objetivo.md).
