<?php

return [
    /*
     * Durée de validité d'un code de rattachement volontaire (minutes).
     */
    'code_ttl_minutes' => (int) env('RATTACHEMENT_CODE_TTL_MINUTES', 5),

    /*
     * Nombre maximal de tentatives infructueuses avant révocation automatique.
     */
    'code_max_attempts' => (int) env('RATTACHEMENT_CODE_MAX_ATTEMPTS', 5),

    /*
     * Durée de validité d'une demande de regroupement ou de changement d'email (minutes).
     */
    'confirmation_ttl_minutes' => (int) env('RATTACHEMENT_CONFIRMATION_TTL_MINUTES', 15),
];
