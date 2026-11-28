<?php

return [
    'required' => 'El campo :attribute es obligatorio.',
    'email' => 'Ingresá un correo válido.',
    'unique' => 'El valor de :attribute ya está registrado.',
    'decimal' => 'El campo :attribute admite hasta :max decimales.',
    'between' => ['numeric' => 'El campo :attribute debe estar entre :min y :max.'],
    'min' => ['string' => 'El campo :attribute debe tener al menos :min caracteres.'],
    'max' => ['string' => 'El campo :attribute admite hasta :max caracteres.', 'numeric' => 'El valor máximo es :max.'],
    'confirmed' => 'Las contraseñas no coinciden.',
    'digits' => 'El campo :attribute debe tener :digits dígitos.',
    'integer' => 'El campo :attribute debe ser un número entero.',
    'date' => 'Ingresá una fecha válida.',
    'date_format' => 'El campo :attribute debe tener el formato :format.',
    'after_or_equal' => 'El campo :attribute debe ser una fecha igual o posterior a :date.',
    'exists' => 'La opción seleccionada en :attribute no es válida.',
    'url' => 'Ingresá una dirección web válida.',
    'in' => 'Seleccioná una opción válida.',
    'gt' => ['numeric' => 'El campo :attribute debe ser mayor a :value.'],
    'password' => ['mixed' => 'La contraseña debe incluir mayúsculas y minúsculas.', 'numbers' => 'La contraseña debe incluir un número.'],
];
