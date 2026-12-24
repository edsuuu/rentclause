<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;

test('coluna de dinheiro é inteira', function (): void {
    $moneyColumns = [];
    foreach (Schema::getTables() as $table) {
        foreach (Schema::getColumns($table['name']) as $column) {
            if (str_ends_with($column['name'], '_cents')) {
                $moneyColumns["{$table['name']}.{$column['name']}"] = $column['type_name'];
            }
        }
    }

    expect($moneyColumns)->not->toBeEmpty();
    foreach ($moneyColumns as $column => $type) {
        expect(in_array($type, ['integer', 'int', 'int4', 'int8', 'bigint'], true))->toBeTrue("{$column} é {$type}");
    }
});
