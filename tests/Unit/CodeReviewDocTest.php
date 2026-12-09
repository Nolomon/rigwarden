<?php

/**
 * The PHP blocks in docs/code-review.md whose first line names a file, as
 * the file path and the code under that line.
 *
 * @return list<array{0: string, 1: string}>
 */
function codeReviewExcerpts(): array
{
    $document = (string) file_get_contents(dirname(__DIR__, 2).'/docs/code-review.md');
    preg_match_all('~^```php\n// ([^\n]+)\n(.*?)^```$~ms', $document, $matches, PREG_SET_ORDER);

    return array_map(fn (array $match): array => [$match[1], $match[2]], $matches);
}

test('the fixed version in the code review quotes both of the app\'s real controllers', function () {
    $files = array_column(codeReviewExcerpts(), 0);

    expect($files)->toContain('app/Http/Controllers/MinerPoolController.php')
        ->and($files)->toContain('app/Http/Controllers/Settings/AvatarController.php');
});

test('every excerpt in the code review matches the file it names', function () {
    foreach (codeReviewExcerpts() as [$file, $excerpt]) {
        $path = dirname(__DIR__, 2).'/'.$file;

        expect($path)->toBeFile()
            ->and((string) file_get_contents($path))->toContain($excerpt);
    }
});
