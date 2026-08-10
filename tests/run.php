<?php

/**
 * Dependency-free tests for the parts that do not need Joomla or a database.
 *
 * Run: php tests/run.php
 *
 * The database side of this plugin cannot be exercised here — it reads the live
 * ARS tables on the download server. What CAN be tested is every decision made
 * about that data once it arrives, and those are the decisions that would fail
 * quietly: picking the highest version, reading an environments column written
 * in two different shapes, and parsing the tag syntax.
 *
 * @package     CWM.Plugin
 * @subpackage  Content.Cwmlatest
 *
 * @copyright   (C) Christian Web Ministries. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

\define('_JEXEC', 1);

require __DIR__ . '/../src/Helper/ArsLatest.php';

use Cwm\Plugin\Content\Cwmlatest\Helper\ArsLatest;

$passed = 0;
$failed = 0;

/**
 * Assert two values match.
 *
 * @param   mixed   $expected  Expected value
 * @param   mixed   $actual    Actual value
 * @param   string  $label     What is being asserted
 *
 * @return  void
 */
function is_same(mixed $expected, mixed $actual, string $label): void
{
    global $passed, $failed;

    if ($expected === $actual) {
        $passed++;
        echo "  \033[32mPASS\033[0m {$label}\n";

        return;
    }

    $failed++;
    echo "  \033[31mFAIL\033[0m {$label}\n";
    echo '       expected: ' . var_export($expected, true) . "\n";
    echo '       actual:   ' . var_export($actual, true) . "\n";
}

/**
 * Build a release row.
 *
 * @param   string  $version  Version string
 *
 * @return  object
 */
function rel(string $version): object
{
    return (object) ['id' => 1, 'version' => $version];
}

echo "highestVersion()\n";

// The reason this is sorted in PHP at all. A string sort puts 9.2.8 on top,
// and the 9.x releases are still published on this site.
is_same(
    '10.5.7',
    ArsLatest::highestVersion([rel('9.2.8'), rel('10.5.7'), rel('10.2.2')])?->version,
    '10.5.7 beats 9.2.8 — the string-sort trap'
);
is_same('10.5.7', ArsLatest::highestVersion([rel('10.5.7'), rel('10.5.7-rc1')])?->version, 'a final beats its own rc');
is_same('10.5.10', ArsLatest::highestVersion([rel('10.5.9'), rel('10.5.10')])?->version, '10.5.10 beats 10.5.9');
is_same(null, ArsLatest::highestVersion([]), 'no releases yields null, not an empty version');

echo "\nparseEnvironments()\n";

is_same([45, 46, 48], ArsLatest::parseEnvironments('["45","46","48"]'), 'JSON array of strings');
is_same([45, 46, 48], ArsLatest::parseEnvironments('45,46,48'), 'comma-separated list');
is_same([45, 46], ArsLatest::parseEnvironments(' 45 , 46 '), 'stray spaces from a hand-edited item');
is_same([], ArsLatest::parseEnvironments(null), 'null column');
is_same([], ArsLatest::parseEnvironments(''), 'empty column');
is_same([45], ArsLatest::parseEnvironments('["45","45"]'), 'duplicates collapse');

echo "\nminimumFor()\n";

$titles = ['PHP 8.3', 'PHP 8.4', 'PHP 8.5', 'Joomla 5', 'Joomla 6'];

is_same('8.3', ArsLatest::minimumFor($titles, 'PHP'), 'PHP floor, not the highest tested');
is_same('5', ArsLatest::minimumFor($titles, 'Joomla'), 'Joomla floor');
is_same(null, ArsLatest::minimumFor($titles, 'WordPress'), 'a platform with no environments yields null');
is_same('8.9', ArsLatest::minimumFor(['PHP 8.10', 'PHP 8.9'], 'PHP'), '8.9 is lower than 8.10 — not a string sort either');
is_same(null, ArsLatest::minimumFor(['Some Environment'], 'PHP'), 'a title with no version is ignored, not guessed at');

// How the platform is really spelled on a release server. The live site showed
// an empty Joomla version because "Joomla!" failed a strict prefix match.
is_same('5', ArsLatest::minimumFor(['Joomla! 5', 'Joomla! 6'], 'Joomla'), 'Joomla! with the exclamation mark');
is_same('5', ArsLatest::minimumFor(['Joomla 5.x', 'Joomla 6.x'], 'Joomla'), 'a 5.x wildcard suffix');
is_same('5.1', ArsLatest::minimumFor(['Joomla 5.1+', 'Joomla 6.0'], 'Joomla'), 'a 5.1+ floor');
is_same('8.3', ArsLatest::minimumFor(['PHP: 8.3', 'PHP: 8.4'], 'PHP'), 'a colon after the platform');
is_same('5', ArsLatest::minimumFor(['Joomla - 5', 'Joomla - 6'], 'Joomla'), 'a dash separator');

echo "\nTAG_PATTERN\n";

/**
 * Extract field + options from a tag.
 *
 * @param   string  $text  Article text
 *
 * @return  array<int, array{0: string, 1: array<string, string>}>
 */
function tags(string $text): array
{
    preg_match_all(ArsLatest::TAG_PATTERN, $text, $matches, PREG_SET_ORDER);

    return array_map(
        static fn (array $m): array => [strtolower($m[1] ?? '') ?: 'version', ArsLatest::parseOptions($m[2] ?? '')],
        $matches
    );
}

is_same([['version', []]], tags('Current release {cwmlatest}'), 'bare tag defaults to version');
is_same([['php', []]], tags('Needs PHP {cwmlatest php}'), 'named field');
is_same([['version', ['category' => '5']]], tags('{cwmlatest version category=5}'), 'field plus option');
is_same([['date', ['format' => 'Y-m-d']]], tags('{cwmlatest date format=Y-m-d}'), 'format option');
is_same([['version', []], ['php', []]], tags('{cwmlatest} and {cwmlatest php}'), 'two tags in one paragraph');
is_same([], tags('An email like {not_a_tag} is left alone'), 'unrelated braces are not touched');
is_same([['version', []]], tags('{CWMLATEST}'), 'tag is case-insensitive');

echo "\nextractItem() — the 1.0.0 bug\n";

$article = (object) ['text' => 'hello'];

// Joomla 5/6: a typed event exposing getItem(). This is what actually runs.
$typed = new class ($article) {
    public function __construct(private object $item)
    {
    }

    public function getItem(): object
    {
        return $this->item;
    }

    public function getArguments(): array
    {
        return ['context' => 'com_content.article', 'subject' => $this->item, 'params' => null, 'page' => 0];
    }
};

// The shape 1.0.0 assumed: numeric arguments. getArguments()[1] is null on the
// real event, which is why every article silently returned early.
$named = new class ($article) {
    public function __construct(private object $item)
    {
    }

    public function getArguments(): array
    {
        return ['context' => 'com_content.article', 'subject' => $this->item, 'params' => null, 'page' => 0];
    }
};

$legacy = new class ($article) {
    public function __construct(private object $item)
    {
    }

    public function getArguments(): array
    {
        return ['com_content.article', $this->item, null, 0];
    }
};

is_same($article, ArsLatest::extractItem($typed), 'typed event via getItem()');
is_same($article, ArsLatest::extractItem($named), 'named arguments, no getItem() — the case that broke');
is_same($article, ArsLatest::extractItem($legacy), 'legacy positional arguments still work');
is_same(null, ArsLatest::extractItem(new class () {
    public function getArguments(): array
    {
        return ['context' => 'com_content.article'];
    }
}), 'an event carrying no item yields null, not a crash');

echo "\n";

if ($failed > 0) {
    echo "\033[31m{$failed} failed\033[0m, {$passed} passed\n";

    exit(1);
}

echo "\033[32mAll {$passed} assertions passed.\033[0m\n";
