<?php
namespace MvcLite;

/**
 * CPresenter — framework-level presentation primitives.
 * No container, no DB, no session, no query layer. Pure formatting only.
 *
 *   CController  -> BaseController  -> Fbsq
 *   CPresenter   -> BasePresenter   -> FbsqPagePresenter
 */
abstract class CPresenter
{
    protected function e($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    protected function fmtDate($d, string $format = 'M j, Y'): string
    {
        if ($d === null || $d === '' || $d === false) {
            return '';
        }
        $ts = is_numeric($d) ? (int) $d : strtotime((string) $d);
        return $ts ? date($format, $ts) : '';
    }

    protected function yesNo($v, string $yes = 'Yes', string $no = 'No'): string
    {
        return $v ? $yes : $no;
    }

    protected function pluralize(int $n, string $singular, ?string $plural = null): string
    {
        $plural ??= $singular . 's';
        return $n . ' ' . ($n === 1 ? $singular : $plural);
    }

    protected function qsLink(array $params): string
    {
        return '?' . http_build_query($params);
    }

    protected function truncate(string $s, int $len = 60, string $ellipsis = '…'): string
    {
        if (mb_strlen($s) <= $len) {
            return $s;
        }
        return mb_substr($s, 0, $len - mb_strlen($ellipsis)) . $ellipsis;
    }

    protected function humanize(string $s): string
    {
        return ucwords(str_replace(['_', '-'], ' ', $s));
    }
}