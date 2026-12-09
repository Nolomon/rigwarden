<?php

use App\Http\Requests\Settings\AvatarUpdateRequest;

/**
 * A size such as "3M" (PHP) or "4m" (nginx) in bytes.
 */
function sizeInBytes(string $size): int
{
    preg_match('/^(\d+)([kmg]?)$/i', trim($size), $parts);

    return (int) $parts[1] * match (strtolower($parts[2])) {
        'k' => 1024,
        'm' => 1024 ** 2,
        'g' => 1024 ** 3,
        default => 1,
    };
}

test('an avatar at the app\'s size limit gets through PHP and nginx', function () {
    $root = dirname(__DIR__, 2);

    $rules = implode('|', array_filter((new AvatarUpdateRequest)->rules()['avatar'], is_string(...)));
    preg_match('/max:(\d+)/', $rules, $max);
    $appLimit = (int) $max[1] * 1024;

    $php = (array) parse_ini_file("{$root}/deploy/php/99-rigwarden.ini");
    preg_match('/^\s*client_max_body_size\s+(\S+);/m', (string) file_get_contents("{$root}/deploy/nginx/rigwarden.conf"), $nginx);

    // A multipart body is a little larger than the file it carries, so each
    // limit must be strictly above the one before, except nginx's, which only
    // has to let through anything PHP accepts.
    expect($appLimit)->toBe(2 * 1024 ** 2)
        ->and(sizeInBytes($php['upload_max_filesize']))->toBeGreaterThan($appLimit)
        ->and(sizeInBytes($php['post_max_size']))->toBeGreaterThan(sizeInBytes($php['upload_max_filesize']))
        ->and(sizeInBytes($nginx[1]))->toBeGreaterThanOrEqual(sizeInBytes($php['post_max_size']));
});
