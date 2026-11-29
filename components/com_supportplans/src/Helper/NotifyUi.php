<?php
namespace Support\Component\Supportplans\Site\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;

/** Small rendering helpers shared by the tmpl/notify templates. */
final class NotifyUi
{
    public static function e($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }

    public static function url(string $query = '', bool $xhtml = true): string
    {
        return OfferHelper::url('view=notify' . ($query !== '' ? '&' . ltrim($query, '&') : ''), $xhtml);
    }

    /** POST form with one button (every change goes through POST + form token). */
    public static function button(string $task, array $fields, string $label, string $confirm = '', string $class = 'btn btn-sm btn-outline-primary'): string
    {
        $html = '<form class="sp-inline-form" method="post" action="' . self::e(OfferHelper::url('task=' . (strpos($task, '.') !== false ? $task : 'notify.' . $task), false)) . '"'
            . ($confirm !== '' ? ' onsubmit="return confirm(' . self::e(json_encode($confirm, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) . ');"' : '') . '>';
        foreach ($fields as $k => $v) {
            $html .= '<input type="hidden" name="' . self::e($k) . '" value="' . self::e($v) . '">';
        }
        return $html . HTMLHelper::_('form.token') . '<button class="' . self::e($class) . '">' . self::e($label) . '</button></form>';
    }

    public static function status(string $status, array $labels): string
    {
        $map = ['active' => 'accepted', 'sent' => 'accepted', 'queued' => 'sent', 'sending' => 'sent', 'failed' => 'rejected', 'suspended' => 'rejected', 'draft' => 'draft', 'paused' => 'paused', 'cancelled' => 'rejected'];
        return '<span class="sp-offer-status is-' . ($map[$status] ?? 'draft') . '">' . self::e($labels[$status] ?? $status) . '</span>';
    }

    public static function expiry(?string $ymd, string $status = 'active', bool $stacked = false): string
    {
        if (!$ymd) {
            return '<span class="sp-offer-status">χωρίς λήξη</span>';
        }
        $d = Notify::daysUntil($ymd);
        $date = self::e(Notify::dateGr($ymd));
        // $stacked: the date, and under it the days (narrow tables).
        $pill = static fn(string $cls, string $note) => $stacked
            ? '<span class="sp-offer-status sp-n-exp ' . $cls . '"><b>' . $date . '</b>' . ($note !== '' ? '<small>' . $note . '</small>' : '') . '</span>'
            : '<span class="sp-offer-status ' . $cls . '">' . $date . ($note !== '' ? ' · ' . $note : '') . '</span>';
        if ($status !== 'active' || $d === null) {
            return $pill('', '');
        }
        if ($d < 0) {
            return $pill('is-rejected', 'έληξε πριν ' . abs($d) . ' ημ.');
        }
        if ($d === 0) {
            return $pill('sp-n-warn', 'σήμερα');
        }
        if ($d === 1) {
            return $pill('sp-n-warn', 'αύριο');
        }
        return $pill($d <= 30 ? 'sp-n-warn' : 'is-accepted', 'σε ' . $d . ' ημ.');
    }

    /** Sandboxed preview of an e-mail (no scripts, no access to the Service Hub). */
    public static function preview(string $html): string
    {
        return '<iframe class="sp-n-preview" sandbox="" srcdoc="' . self::e($html) . '" title="Προεπισκόπηση email"></iframe>';
    }

    public static function select(string $name, array $options, $current, ?string $placeholder = null, string $attrs = ''): string
    {
        $html = '<select name="' . self::e($name) . '" ' . $attrs . '>';
        if ($placeholder !== null) {
            $html .= '<option value="">' . self::e($placeholder) . '</option>';
        }
        foreach ($options as $v => $l) {
            $html .= '<option value="' . self::e($v) . '"' . ((string) $current === (string) $v ? ' selected' : '') . '>' . self::e($l) . '</option>';
        }
        return $html . '</select>';
    }

    /**
     * The English versions of template fields ("<key>_en"), in a collapsible card: $fields
     * [key => [label, 'input'|'editor'|'textarea', rows]]. Values are the saved ones or the default translation.
     */
    public static function englishFields(array $fields, string $intro = ''): string
    {
        $params = \Joomla\CMS\Component\ComponentHelper::getParams('com_supportplans');
        $html = '<details class="sp-wide sp-n-en"><summary>🇬🇧 English — κείμενα για πελάτες με «Επικοινωνία στα αγγλικά»</summary>'
            . '<p class="sp-n-help">' . ($intro !== '' ? $intro . ' ' : '') . 'Οι μεταβλητές είναι οι ίδιες με τα ελληνικά. Ό,τι μείνει κενό παίρνει την προεπιλεγμένη αγγλική μετάφραση.</p><div class="sp-grid">';
        foreach ($fields as $key => $f) {
            [$label, $type] = [$f[0], $f[1] ?? 'input'];
            $saved = $params->get($key . '_en', null);
            $val = is_string($saved) && trim($saved) !== '' ? $saved : (Notify::DEFAULTS_EN[$key] ?? '');
            $name = self::e($key . '_en');
            if ($type === 'input') {
                $html .= '<label class="sp-wide">' . self::e($label) . '<input name="' . $name . '" value="' . self::e($val) . '"></label>';
            } else {
                $html .= '<div class="sp-wide sp-field"><span class="sp-field-label">' . self::e($label) . '</span><textarea name="' . $name . '" rows="' . (int) ($f[2] ?? 10) . '"'
                    . ($type === 'editor' ? ' data-sp-editor' : '') . '>' . self::e($val) . '</textarea></div>';
            }
        }
        return $html . '</div></details>';
    }
}
