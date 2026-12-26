<?php

declare(strict_types=1);

/*
 * A conta de cada um: a exportação não tem parâmetro, sai sempre a de quem pediu.
 */

return [
    'rows' => [
        'privacy' => ['allow' => ['guest' => 200, '*' => 200]],
        'guarantor.account' => ['allow' => ['*' => 200]],
        'account.export' => ['allow' => ['*' => 200]],
    ],
];
