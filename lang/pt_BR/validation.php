<?php

declare(strict_types=1);

return [
    'required' => 'Preencha :attribute.',
    'accepted' => 'Marque :attribute.',
    'string' => 'O campo :attribute precisa ser texto.',
    'integer' => 'O campo :attribute precisa ser um número.',
    'email' => 'Confira :attribute: o endereço não parece válido.',
    'in' => 'Escolha :attribute da lista.',
    'enum' => 'Escolha :attribute da lista.',
    'exists' => 'Escolha :attribute da lista.',
    'unique' => 'Já existe uma conta com :attribute.',
    'confirmed' => 'As duas senhas não são iguais.',
    'date_format' => 'Confira :attribute.',
    'after' => 'Confira :attribute: precisa ser depois de :date.',
    'after_or_equal' => 'Confira :attribute: precisa ser a partir de :date.',
    'before_or_equal' => 'Confira :attribute: precisa ser até :date.',
    'between' => ['numeric' => 'O campo :attribute precisa ficar entre :min e :max.'],
    'min' => ['string' => 'O campo :attribute precisa de pelo menos :min caracteres.'],
    'max' => ['string' => 'O campo :attribute aceita até :max caracteres.'],

    'attributes' => [
        'name' => 'o nome',
        'cpf' => 'o CPF',
        'email' => 'o e-mail',
        'password' => 'a senha',
        'accepted' => 'o aceite',
        'device_name' => 'o nome do aparelho',
        'platform' => 'o sistema do aparelho',
        'propertyId' => 'o imóvel',
        'tenantEmail' => 'o e-mail do locatário',
        'startsOn' => 'o começo',
        'endsOn' => 'o fim',
        'dueDay' => 'o dia do vencimento',
        'guaranteeType' => 'a garantia',
        'billingMode' => 'quando o aluguel vence',
        'rent' => 'o aluguel',
        'condoFee' => 'o condomínio',
        'propertyTax' => 'o IPTU',
        'discount' => 'o desconto',
    ],
];
