# Protótipo: tela nativa testada sem SDK

Feito em 24/12/2026, numa pasta temporária, para derrubar o maior risco do aplicativo: neste Mac não há Xcode, Android Studio nem SDK, então era preciso saber se alguma tecnologia deixa testar as telas aqui.

## O que foi feito

1. `composer create-project laravel/laravel:^13.0` (veio a 13.49.0, com PHP 8.4.20).
2. `composer require nativephp/mobile:4.10.2 nativephp/mobile-ui:0.12.2` (os dois MIT, do Packagist, sem chave nem repositório privado).
3. `php artisan vendor:publish --tag=nativephp-plugins-provider` e `php artisan native:plugin:register nativephp/mobile-ui`.
4. `php artisan native:make NextCharge` e os três arquivos desta pasta: a tela busca a próxima cobrança na API com o token do aparelho, mostra valor e vencimento e tem o botão de copiar o Pix.
5. `php vendor/bin/phpunit tests/Feature/NextChargeTest.php`.

## Resultado

```
{"tool":"phpunit","result":"passed","tests":1,"passed":1,"assertions":14,"duration_ms":1499}
```

Antes de registrar o `mobile-ui`, o mesmo teste falhou com `Unknown native element <button>`: o teste monta a árvore de elementos nativos de verdade, não só confere texto.

## O que isto prova e o que não prova

- Prova: as telas do aplicativo, o estado, o toque e a chamada à API são testados neste Mac, em PHP, em 1,5 s, sem aparelho, simulador nem SDK.
- Não prova: que o aplicativo compila e roda em Android e iOS. Isso só acontece no CI do GitHub. Como o `SwiftUI` e o `Compose` desenham cada elemento fica fora do teste, por decisão do próprio NativePHP.
