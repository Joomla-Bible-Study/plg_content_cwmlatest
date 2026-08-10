<?php

/**
 * @package     CWM.Plugin
 * @subpackage  Content.Cwmlatest
 *
 * @copyright   (C) Christian Web Ministries. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Cwm\Plugin\Content\Cwmlatest\Helper;

use Joomla\Database\DatabaseInterface;

\defined('_JEXEC') or die;

/**
 * Reads the newest published release for an ARS category.
 *
 * This is the whole point of the plugin: the download site already knows what
 * the current version is, because publishing a release is what puts it there.
 * Anything that retypes that number by hand — a page, an article, a table in
 * the wiki — is a copy that goes stale silently, and proclaim-home.html sat on
 * v10.2.2 while the stream served 10.5.7.
 *
 * @since  1.0.0
 */
class ArsLatest
{
    /**
     * Matches {cwmlatest}, {cwmlatest version}, {cwmlatest php category=5}.
     *
     * Lives here rather than in the plugin class so it can be exercised without
     * booting Joomla. A tag syntax nobody can test is a tag syntax that breaks
     * on the one page that used the unusual form.
     *
     * @var    string
     * @since  1.0.0
     */
    public const TAG_PATTERN = '/\{cwmlatest\s*([a-z_]+)?((?:\s+[a-z_]+=[^\s}]+)*)\s*\}/i';

    /**
     * Resolved releases, keyed by category id, for the life of the request.
     *
     * A page may reference the same product a dozen times — the version in a
     * sentence, the date in a caption, the download in a button — and each one
     * would otherwise be a round trip.
     *
     * @var    array<int, object|null>
     * @since  1.0.0
     */
    private array $cache = [];

    /**
     * Constructor.
     *
     * @param   DatabaseInterface  $db  Database driver for the ARS site
     *
     * @since   1.0.0
     */
    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /**
     * Get the newest published stable release in a category.
     *
     * Returns null when the category has no release the public can see, which
     * callers must treat as "say nothing" rather than "say zero".
     *
     * @param   int  $categoryId  ARS category id
     *
     * @return  object|null  version, releaseDate, downloadUrl, fileSize, environments
     *
     * @since   1.0.0
     */
    public function getLatest(int $categoryId): ?object
    {
        if (\array_key_exists($categoryId, $this->cache)) {
            return $this->cache[$categoryId];
        }

        return $this->cache[$categoryId] = $this->load($categoryId);
    }

    /**
     * Pick the highest version from a set of release rows.
     *
     * Sorted in PHP, never in SQL. `ORDER BY version DESC` is a string sort, so
     * it ranks 9.2.8 above 10.5.7 — the exact case this site has, since the 9.x
     * releases are still published. version_compare understands that 10 follows
     * 9, and it understands that 10.5.7 beats 10.5.7-rc1.
     *
     * @param   array<int, object>  $rows  Release rows carrying a `version`
     *
     * @return  object|null  The highest, or null for an empty set
     *
     * @since   1.0.0
     */
    public static function highestVersion(array $rows): ?object
    {
        $best = null;

        foreach ($rows as $row) {
            if ($best === null || version_compare((string) $row->version, (string) $best->version, '>')) {
                $best = $row;
            }
        }

        return $best;
    }

    /**
     * Split an ARS environments value into environment ids.
     *
     * ARS has stored this as a JSON array and as a comma-separated list at
     * different times, and a hand-edited item can carry stray spaces. Parsing
     * both shapes costs three lines and removes a whole class of "works on my
     * release, empty on yours".
     *
     * @param   string|null  $raw  Raw column value
     *
     * @return  int[]
     *
     * @since   1.0.0
     */
    public static function parseEnvironments(?string $raw): array
    {
        $raw = trim((string) $raw);

        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        $parts   = \is_array($decoded) ? $decoded : explode(',', $raw);

        $ids = [];

        foreach ($parts as $part) {
            $id = (int) trim((string) $part);

            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Reduce environment titles to the minimum version for one platform.
     *
     * "PHP 8.3", "PHP 8.4", "PHP 8.5" is a list of what a release was tested
     * against; what a reader wants on a home page is the floor — 8.3+. Titles
     * that do not carry a version are ignored rather than guessed at.
     *
     * @param   string[]  $titles    Environment titles, e.g. ["PHP 8.3", "Joomla 5"]
     * @param   string    $platform  Platform prefix to match, case-insensitive
     *
     * @return  string|null  Lowest version found, or null when none match
     *
     * @since   1.0.0
     */
    public static function minimumFor(array $titles, string $platform): ?string
    {
        $versions = [];

        foreach ($titles as $title) {
            // Tolerant of how the platform is actually written on a release
            // server: "Joomla! 5" carries an exclamation mark, "Joomla 5.x" a
            // wildcard suffix, and either would fail a strict prefix match. The
            // live site rendered an empty Joomla version for exactly this
            // reason while PHP resolved fine.
            $pattern = '/^' . preg_quote($platform, '/') . '[!\s:.\-]*v?([0-9]+(?:\.[0-9]+)*)/i';

            if (preg_match($pattern, trim($title), $m) === 1) {
                $versions[] = $m[1];
            }
        }

        if ($versions === []) {
            return null;
        }

        usort($versions, static fn (string $a, string $b): int => version_compare($a, $b));

        return $versions[0];
    }

    /**
     * Load one category's newest release and the item that carries its file.
     *
     * @param   int  $categoryId  ARS category id
     *
     * @return  object|null
     *
     * @since   1.0.0
     */
    private function load(int $categoryId): ?object
    {
        $query = $this->db->createQuery()
            ->select($this->db->quoteName(['id', 'version', 'created', 'maturity']))
            ->from($this->db->quoteName('#__ars_releases'))
            ->where($this->db->quoteName('category_id') . ' = :cat')
            ->where($this->db->quoteName('published') . ' = 1')
            ->where($this->db->quoteName('maturity') . ' = ' . $this->db->quote('stable'))
            ->bind(':cat', $categoryId, \Joomla\Database\ParameterType::INTEGER);

        $rows = $this->db->setQuery($query)->loadObjectList() ?: [];

        $release = self::highestVersion($rows);

        if ($release === null) {
            return null;
        }

        $itemQuery = $this->db->createQuery()
            ->select($this->db->quoteName(['url', 'filename', 'type', 'environments', 'filesize']))
            ->from($this->db->quoteName('#__ars_items'))
            ->where($this->db->quoteName('release_id') . ' = :rel')
            ->where($this->db->quoteName('published') . ' = 1')
            ->order($this->db->quoteName('id') . ' ASC')
            ->bind(':rel', $release->id, \Joomla\Database\ParameterType::INTEGER);

        $item = $this->db->setQuery($itemQuery, 0, 1)->loadObject();

        $titles = [];
        $envIds = self::parseEnvironments($item->environments ?? null);

        if ($envIds !== []) {
            $envQuery = $this->db->createQuery()
                ->select($this->db->quoteName('title'))
                ->from($this->db->quoteName('#__ars_environments'))
                ->whereIn($this->db->quoteName('id'), $envIds);

            $titles = $this->db->setQuery($envQuery)->loadColumn() ?: [];
        }

        return (object) [
            'version'     => (string) $release->version,
            'releaseDate' => $release->created ?: null,
            'downloadUrl' => $item->url ?? '',
            'fileSize'    => isset($item->filesize) ? (int) $item->filesize : 0,
            'php'         => self::minimumFor($titles, 'PHP'),
            'joomla'      => self::minimumFor($titles, 'Joomla'),
            'environments' => $titles,
        ];
    }

    /**
     * Parse a tag's ` key=value key=value` tail into an array.
     *
     * @param   string  $raw  The option tail of a tag
     *
     * @return  array<string, string>
     *
     * @since   1.0.0
     */
    public static function parseOptions(string $raw): array
    {
        $options = [];

        if (preg_match_all('/([a-z_]+)=([^\s}]+)/i', $raw, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $match) {
                $options[strtolower($match[1])] = $match[2];
            }
        }

        return $options;
    }

    /**
     * Pull the content item out of whatever shape the event arrives in.
     *
     * Joomla 5/6 dispatches onContentPrepare as a typed ContentPrepareEvent
     * whose arguments are NAMED — context, subject, params, page. Reading
     * getArguments()[1], the way the positional signature invites, returns null,
     * and a plugin written that way returns early on every article without ever
     * erroring. That is exactly how 1.0.0 shipped and why the tags rendered
     * literally on proclaim-home.html.
     *
     * getItem() is the documented accessor and is what core plugins use. The
     * fallbacks exist because this plugin can also be reached from a module or
     * a third-party dispatcher that still passes the legacy positional shape,
     * and silently doing nothing is the one behaviour worth engineering against.
     *
     * @param   object  $event  The dispatched event
     *
     * @return  object|null  The content item, or null when there is none
     *
     * @since   1.0.1
     */
    public static function extractItem(object $event): ?object
    {
        if (method_exists($event, 'getItem')) {
            $item = $event->getItem();

            if (\is_object($item)) {
                return $item;
            }
        }

        if (!method_exists($event, 'getArguments')) {
            return null;
        }

        $arguments = $event->getArguments();

        foreach (['subject', 1] as $key) {
            if (isset($arguments[$key]) && \is_object($arguments[$key])) {
                return $arguments[$key];
            }
        }

        return null;
    }
}
