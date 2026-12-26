<?php

declare(strict_types=1);

arch('todo arquivo da aplicação declara tipos estritos')->expect('App')->toUseStrictTypes();

arch('classes são finais')->expect('App')->classes()->toBeFinal();

arch('o domínio não conhece o framework nem o banco')->expect('App\Domain')->not->toUse(['Illuminate', 'App\Models', 'App\Services']);

arch('nada de depuração esquecida')->expect(['dd', 'dump', 'ray', 'var_dump'])->not->toBeUsed();

test('tela, controlador e comando não gravam contrato, cobrança nem pagamento', function (): void {
    $files = [];
    foreach (['Livewire', 'Http', 'Console', 'Policies'] as $folder) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path($folder), FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[] = (string) $file;
        }
    }

    expect($files)->not->toBeEmpty();
    $models = 'Lease|LeaseVersion|LeaseTerm|Signature|Charge|ChargeItem|Payment|PaymentRequest|PaymentEvent|PaymentAccount|Receipt|ReceiptCounter|Refund|Notice|FakeCharge|FakeRefund|Document|ExitRequest|Settlement|Inspection|InspectionRoom|InspectionPhoto|MaintenanceRequest|MaintenanceMessage|PropertyManager|Consent|DocumentAccess|AuditEntry';
    foreach ($files as $file) {
        $code = (string) file_get_contents($file);
        expect(preg_match("/\b({$models})::(query\(\)[^;]*->)?(create|insert|insertOrIgnore|update|delete|upsert|firstOrCreate|updateOrCreate)\(/", $code))
            ->toBe(0, basename($file).' grava direto no banco');
    }
});

test('regra de contrato e de dinheiro só pergunta a hora ao BusinessClock', function (): void {
    foreach (['Domain', 'Services/Leases'] as $folder) {
        foreach (glob(app_path("{$folder}/*.php")) ?: [] as $file) {
            expect(preg_match('/\b(now|today)\(\)/', (string) preg_replace('/BusinessClock::(now|today)\(\)/', '', (string) file_get_contents($file))))
                ->toBe(0, basename($file).' usa a hora direto');
        }
    }
});
