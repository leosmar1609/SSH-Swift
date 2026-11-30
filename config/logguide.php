<?php

return [

    /*
    | Onde fica o log da API em cada servidor. Marcadores entre chaves usam o
    | formato de data do PHP: {Y} = ano (2026), {m} = mês com zero (03),
    | {d} = dia com zero (25), {n}/{j} = mês/dia sem zero.
    | Administradores podem trocar o caminho por conexão na própria tela.
    */
    'path_pattern' => env('LOG_GUIDE_PATH', '/var/www/html/node-api/storage/api/log/NOVO/{Y}/{m}/{d}/Log_Dev.log'),

    // Limites do que volta do servidor (protege a memória do painel).
    'max_call_bytes'    => (int) env('LOG_GUIDE_MAX_CALL_BYTES', 5 * 1024 * 1024),
    'max_summary_bytes' => (int) env('LOG_GUIDE_MAX_SUMMARY_BYTES', 25 * 1024 * 1024),

    // Tempo máximo de um comando no servidor (arquivos grandes levam alguns segundos).
    'timeout' => (int) env('LOG_GUIDE_TIMEOUT', 90),
];
