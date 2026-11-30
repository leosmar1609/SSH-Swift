<?php

return [

    // Tabela e colunas analisadas (fixas no código: nunca vêm da tela).
    'table'        => env('TABULACOES_TABLE', 'tabulacaooper'),
    'col_date'     => env('TABULACOES_COL_DATE', 'instanteocorrencia'),
    'col_tab'      => env('TABULACOES_COL_TAB', 'codtabulacao'),
    'col_id'       => env('TABULACOES_COL_ID', 'id'),

    // Proteções: tempo máximo por consulta e tamanho das listas.
    'query_timeout_seconds' => (int) env('TABULACOES_QUERY_TIMEOUT', 60),
    'connect_timeout'       => (int) env('TABULACOES_CONNECT_TIMEOUT', 10),
    'max_rows'              => 500,
    'max_export_rows'       => (int) env('TABULACOES_MAX_EXPORT', 200000),
];
