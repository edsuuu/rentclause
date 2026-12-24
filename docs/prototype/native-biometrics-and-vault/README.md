# Protótipo: biometria e token sem plugin pago

Feito em 24/12/2026, numa pasta temporária, para derrubar o risco que apareceu ao conferir o plano: os plugins oficiais do NativePHP para cofre (`nativephp/mobile-secure-storage`), biometria (`nativephp/mobile-biometrics`) e notificação (`nativephp/mobile-firebase`) não estão no Packagist. Ficam no repositório privado `plugins.nativephp.com`, com licença `proprietary` e chave de compra.

## O que foi feito

1. `composer create-project "laravel/laravel:^13.0"` (13.49.0, PHP 8.4.20) e `composer require nativephp/mobile:4.10.2 nativephp/mobile-ui:0.12.2`.
2. `php artisan native:plugin:create rentclause/biometrics --namespace=Biometric --path=plugins/biometrics -n`: gerou o plugin local com `nativephp.json`, PHP, `BiometricFunctions.swift` e `BiometricFunctions.kt`, sem chave nem conta.
3. No manifesto, a função passou a se chamar `Biometric.Prompt`, o nome que a fachada `Biometrics` do núcleo (MIT) chama. `composer config repositories.biometrics path plugins/biometrics`, `composer require "rentclause/biometrics:@dev"`, `php artisan native:plugin:register rentclause/biometrics`.
4. A tela `Unlock` desta pasta: pede a biometria pela fachada do núcleo, ouve o evento `Completed` e só abre se o token guardado com `Crypt` for decifrado.
5. `php vendor/bin/phpunit tests/Feature/UnlockTest.php`.

## Resultado

```
{"tool":"phpunit","result":"passed","tests":1,"passed":1,"assertions":17,"duration_ms":89}
```

`php artisan native:plugin:validate` respondeu `OK` para o plugin local.

## O que isto prova e o que não prova

- Prova: plugin local se cria, instala e registra sem licença; a fachada do núcleo chama `Biometric.Prompt`; biometria negada não abre; token cifrado não aparece em claro; token que a chave do aparelho não decifra manda entrar de novo. Tudo testado aqui, em PHP.
- Prova contra: `native:plugin:validate` continuou dizendo `OK` com a classe Kotlin renomeada para um nome que o manifesto não declara. O projeto precisa de teste próprio que compare o manifesto com o Swift e o Kotlin.
- O atributo de escuta em tela nativa é `Native\Mobile\Attributes\On`. `OnNative` depende do Livewire e quebra sem ele.
- Não prova: o Swift e o Kotlin da biometria (aqui ficou o esqueleto gerado), nem que a chave do aparelho está mesmo no Keychain e no Keystore. Isso é o que a documentação diz (`digging-deeper/security`) e só se confere em aparelho ou no CI.
