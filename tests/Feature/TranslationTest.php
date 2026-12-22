<?php

use Symfony\Component\Finder\Finder;

/*
| Le texte français sert de clé de traduction. Ces tests relisent le code : un texte
| ajouté sans sa traduction, ou une valeur « :nom » oubliée, fait échouer la suite.
*/

/** @return list<string> */
function interfaceTexts(): array
{
    $string = "'((?:[^'\\\\]|\\\\.)*)'";
    $calls = [
        // $t('…'), t('…'), __('…')
        "/(?<![\\w.])(?:\\\$?t|__)\\(\\s*{$string}/u",
        // $tn(n, '…', '…')
        "/\\\$?tn\\([^']*?,\\s*{$string}\\s*,\\s*{$string}/u",
    ];
    // Phrases rangées dans un tableau, puis affichées par $t(…) : majuscule initiale ou lettre accentuée.
    $isSentence = fn (string $text) => preg_match('/^\p{Lu}(?:\p{Ll}{2}|[\p{Ll}\']* \p{L}{2})|[à-ÿÀ-Ý]/u', $text) === 1;
    $isTechnical = fn (string $text) => in_array($text, ['Français', 'English', 'Content-Type', 'Accept'], true);
    $files = Finder::create()->files()->in([resource_path('js'), app_path()])->exclude(['routes', 'actions', 'wayfinder'])->name(['*.vue', '*.ts', '*.php']);
    $texts = [];

    foreach ($files as $file) {
        // Sans les commentaires, qui contiennent des apostrophes.
        $code = preg_replace(['#/\*.*?\*/#s', '#(?<!:)//.*$#m', '/<!--.*?-->/s'], '', $file->getContents());

        foreach ($calls as $pattern) {
            preg_match_all($pattern, $code, $matches);
            array_push($texts, ...array_merge(...array_slice($matches, 1)));
        }

        if ($file->getExtension() !== 'php') {
            preg_match_all("/{$string}/u", $code, $matches);
            array_push($texts, ...array_filter($matches[1], fn (string $t) => $isSentence($t) && ! $isTechnical($t)));
        }
    }

    // Libellés des énumérations et du journal, titres et textes des notifications.
    foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
        $pattern = preg_match('/Enums|ActivityLabels/', $file->getRelativePathname()) ? "/=> {$string}/u" : "/\\b(?:title|body): (?:[^,\n]*? \? {$string} : )?{$string}/u";
        preg_match_all($pattern, $file->getContents(), $matches);
        array_push($texts, ...array_filter(array_merge(...array_slice($matches, 1)), fn (string $t) => ! str_contains($t, '.dashboard')));
    }

    return array_values(array_unique(array_filter(array_map(stripslashes(...), $texts), fn (string $t) => preg_match('/\p{L}{2}/u', $t) === 1)));
}

it('traduit tous les textes de l\'interface', function (string $locale) {
    $translations = json_decode(file_get_contents(lang_path("{$locale}.json")), true, flags: JSON_THROW_ON_ERROR);

    expect(array_values(array_diff(interfaceTexts(), array_keys($translations))))->toBe([]);
})->with(['ar', 'en']);

it('garde les valeurs « :nom » dans chaque traduction', function (string $locale) {
    $translations = json_decode(file_get_contents(lang_path("{$locale}.json")), true, flags: JSON_THROW_ON_ERROR);
    $values = function (string $text): array {
        preg_match_all('/:[a-z]+/', $text, $matches);
        sort($matches[0]);

        return $matches[0];
    };

    foreach ($translations as $french => $translated) {
        expect($values($translated))->toBe($values($french), "« {$french} » ({$locale})");
    }
})->with(['ar', 'en']);
