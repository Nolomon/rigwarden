<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Agent guidelines
    |--------------------------------------------------------------------------
    |
    | Boost writes Claude Code's guidelines into CLAUDE.md whenever one exists,
    | even a local, ignored one. Pin them to AGENTS.md, the project guide.
    |
    */

    'agents' => [
        'claude_code' => [
            'guidelines_path' => 'AGENTS.md',
        ],
    ],

];
