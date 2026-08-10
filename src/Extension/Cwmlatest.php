<?php

/**
 * @package     CWM.Plugin
 * @subpackage  Content.Cwmlatest
 *
 * @copyright   (C) Christian Web Ministries. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Cwm\Plugin\Content\Cwmlatest\Extension;

use Cwm\Plugin\Content\Cwmlatest\Helper\ArsLatest;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\EventInterface;
use Joomla\Event\SubscriberInterface;

\defined('_JEXEC') or die;

/**
 * Replaces {cwmlatest ...} in article text with the current release details,
 * read live from this site's own ARS tables.
 *
 * Written because proclaim-home.html said v10.2.2 while the update stream
 * served 10.5.7. Nobody forgot in the careless sense — the page simply had no
 * relationship to the release, so keeping the two in step was an act of memory
 * repeated forever. A page that reads the same rows ARS publishes cannot drift
 * from them.
 *
 * @since  1.0.0
 */
final class Cwmlatest extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    /**
     * Returns the events this plugin subscribes to.
     *
     * @return  array
     *
     * @since   1.0.0
     */
    public static function getSubscribedEvents(): array
    {
        return ['onContentPrepare' => 'onContentPrepare'];
    }

    /**
     * Replace every tag in the item being prepared.
     *
     * @param   EventInterface  $event  The content event
     *
     * @return  void
     *
     * @since   1.0.0
     */
    public function onContentPrepare(EventInterface $event): void
    {
        $item = ArsLatest::extractItem($event);

        if ($item === null) {
            return;
        }

        // text is what com_content assembles for a rendered article. The intro
        // and full fields are handled too, because not every context sets text
        // and a tag that works on the article but not in a blog teaser is worse
        // than one that never worked.
        foreach (['text', 'introtext', 'fulltext'] as $property) {
            if (!isset($item->$property) || !\is_string($item->$property)) {
                continue;
            }

            if (stripos($item->$property, '{cwmlatest') === false) {
                continue;
            }

            $item->$property = preg_replace_callback(
                ArsLatest::TAG_PATTERN,
                fn (array $m): string => $this->resolve(
                    strtolower($m[1] ?? '') ?: 'version',
                    ArsLatest::parseOptions($m[2] ?? '')
                ),
                $item->$property
            ) ?? $item->$property;
        }
    }

    /**
     * Produce the replacement text for one tag.
     *
     * Every failure path returns the configured fallback rather than an empty
     * string or an exception. This runs inside a public page: a database that
     * is briefly unreachable, a category that was renumbered, a release nobody
     * published yet — none of those should take the page down or leave a
     * sentence reading "Proclaim  is available". The fallback is deliberately
     * something a human notices in review but a visitor can still read.
     *
     * @param   string                 $field    Requested field
     * @param   array<string, string>  $options  Tag options
     *
     * @return  string
     *
     * @since   1.0.0
     */
    private function resolve(string $field, array $options): string
    {
        $fallback   = (string) $this->params->get('fallback', '');
        $categoryId = (int) ($options['category'] ?? $this->params->get('category_id', 1));

        try {
            $latest = (new ArsLatest($this->getDatabase()))->getLatest($categoryId);
        } catch (\Throwable) {
            return $fallback;
        }

        if ($latest === null) {
            return $fallback;
        }

        return match ($field) {
            'version'  => $latest->version,
            'date'     => $this->formatDate($latest->releaseDate, $options['format'] ?? null) ?: $fallback,
            'download' => $latest->downloadUrl ?: $fallback,
            'php'      => $latest->php !== null ? $latest->php . '+' : $fallback,
            'joomla'   => $latest->joomla !== null ? $latest->joomla . '+' : $fallback,
            'size'     => $latest->fileSize > 0 ? $this->formatSize($latest->fileSize) : $fallback,
            // Not documented for use in prose: prints what the plugin resolved,
            // so the values can be confirmed on the live site before any page
            // depends on them.
            'debug'    => htmlspecialchars(json_encode($latest, JSON_PRETTY_PRINT) ?: '', ENT_QUOTES, 'UTF-8'),
            default    => $fallback,
        };
    }

    /**
     * Format a release date, defaulting to the site's date format.
     *
     * @param   string|null  $raw     Stored datetime
     * @param   string|null  $format  Optional PHP date format from the tag
     *
     * @return  string
     *
     * @since   1.0.0
     */
    private function formatDate(?string $raw, ?string $format): string
    {
        if ($raw === null || $raw === '' || str_starts_with($raw, '0000')) {
            return '';
        }

        try {
            return (new Date($raw))->format($format ?: 'j F Y', true);
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Format a byte count for a download button.
     *
     * @param   int  $bytes  File size in bytes
     *
     * @return  string
     *
     * @since   1.0.0
     */
    private function formatSize(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1) . ' MB';
        }

        return max(1, (int) round($bytes / 1024)) . ' KB';
    }
}
