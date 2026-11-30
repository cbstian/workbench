<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Dominios de redirección OAuth
    |--------------------------------------------------------------------------
    |
    | Clientes MCP (Claude, ChatGPT, Cursor…) se registran solos y cada uno
    | trae su propia redirect URI https. "*" los admite; el registro público
    | está limitado a 10 peticiones por minuto en routes/ai.php.
    |
    */

    'redirect_domains' => [
        '*',
    ],

    /*
    |--------------------------------------------------------------------------
    | Esquemas de escritorio
    |--------------------------------------------------------------------------
    |
    | Cursor, VS Code y Claude de escritorio redirigen a un esquema propio
    | (cursor://, vscode://, claude://) en lugar de https. Sin esta lista el
    | registro OAuth rechaza esa URI.
    |
    */

    'custom_schemes' => [
        'claude',
        'cursor',
        'vscode',
    ],

    /*
    |--------------------------------------------------------------------------
    | Emisor OAuth
    |--------------------------------------------------------------------------
    |
    | null usa APP_URL (url('/')). Tiene que ser el origen HTTPS público que
    | el cliente MCP configura; los documentos /.well-known se arman con él.
    |
    */

    'authorization_server' => null,

];
