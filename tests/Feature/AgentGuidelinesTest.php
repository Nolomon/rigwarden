<?php

use Illuminate\Filesystem\Filesystem;
use Laravel\Boost\Install\Agents\ClaudeCode;

test('Boost writes Claude Code guidelines to AGENTS.md even if a CLAUDE.md exists', function () {
    $directory = sys_get_temp_dir().'/boost-'.bin2hex(random_bytes(6));
    mkdir($directory);
    touch("{$directory}/CLAUDE.md");
    app()->setBasePath($directory);

    try {
        expect(app(ClaudeCode::class)->guidelinesPath())->toBe('AGENTS.md');
    } finally {
        (new Filesystem)->deleteDirectory($directory);
    }
});
