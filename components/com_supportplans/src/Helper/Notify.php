<?php
namespace Support\Component\Supportplans\Site\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Uri\Uri;

/**
 * Clients, service catalogue, client services, renewal reminders, maintenance reports,
 * campaigns and the e-mail queue ("Πελάτες & Ειδοποιήσεις").
 *
 * Every e-mail is first written to #__supportplans_notify_messages (the queue and the log),
 * then sent by the queue: from the Joomla Scheduled Task "Dashboard – Ειδοποιήσεις"
 * or immediately for manual actions. Each message is claimed with an atomic UPDATE before
 * it is sent, so two overlapping runs never send the same message twice.
 */
final class Notify
{
    public const T_CLIENTS = '#__supportplans_clients';
    public const T_CATALOG = '#__supportplans_catalog';
    public const T_SERVICES = '#__supportplans_client_services';
    public const T_REPORTS = '#__supportplans_notify_reports';
    public const T_CAMPAIGNS = '#__supportplans_notify_campaigns';
    public const T_MESSAGES = '#__supportplans_notify_messages';
    /** One row per (client service, expiry date, reminder day) already covered by a reminder. */
    public const T_SENT = '#__supportplans_notify_sent';
    /** Payments / renewals recorded with "Πληρώθηκε" (history per client service). */
    public const T_RENEWALS = '#__supportplans_renewals';
    public const T_INVOICES = '#__supportplans_invoices';
    public const INVOICE_STATUSES = ['open' => 'Ανεξόφλητο', 'paid' => 'Εξοφλήθηκε'];

    public const MAX_ATTEMPTS = 3;
    public const DEFAULT_REMINDER_DAYS = '30,14,7,1,0,-3';

    public const SERVICE_STATUSES = ['active' => 'Ενεργή', 'paused' => 'Σε παύση', 'suspended' => 'Σε αναστολή', 'cancelled' => 'Διακόπηκε'];
    public const CLIENT_STATUSES = ['active' => 'Ενεργός', 'inactive' => 'Ανενεργός'];
    public const KINDS = ['renewal' => 'Υπενθύμιση ανανέωσης', 'invoice' => 'Υπενθύμιση πληρωμής', 'report' => 'Αναφορά maintenance', 'campaign' => 'Ενημέρωση', 'greeting' => 'Ευχές ονομαστικής εορτής', 'siteupdate' => 'Ενημερώσεις site', 'test' => 'Δοκιμαστικό'];
    public const MESSAGE_STATUSES = ['queued' => 'Σε αναμονή', 'sending' => 'Αποστέλλεται', 'sent' => 'Εστάλη', 'failed' => 'Απέτυχε', 'cancelled' => 'Ακυρώθηκε'];

    /* ================================================================ settings */

    public static function defaults(): array
    {
        return [
            'notify_from_name'       => '',
            'notify_from_email'      => '',
            'notify_reply_to'        => '',
            'notify_bcc'             => '',
            // Central archive (v1.36.0): a hidden copy of every message to the clients (not the codes).
            'notify_archive_email'   => '',
            // Salutation of the emails when the client has none of their own ("Αγαπητέ κύριε …").
            'notify_greeting'        => 'Αγαπητέ/ή πελάτη',
            // Added to the renewal reminders after the first one of the same expiry.
            'notify_paid_notice'     => 'Αν η υπηρεσία έχει ήδη εξοφληθεί, παρακαλούμε αγνοήστε το παρόν μήνυμα.',
            'notify_paid_notice_multi' => 'Αν οι υπηρεσίες έχουν ήδη εξοφληθεί, παρακαλούμε αγνοήστε το παρόν μήνυμα.',
            // Reminders after the expiry: the payment may not have been recorded yet.
            'notify_paid_notice_after' => 'Αν έχετε ήδη πραγματοποιήσει την πληρωμή, παρακαλούμε επικοινωνήστε μαζί μας.',
            // Sender per document type (offer / structure / plan); empty = the sender above.
            'doc_offer_from_name' => '', 'doc_offer_from_email' => '', 'doc_offer_reply_to' => '', 'doc_offer_bcc' => '',
            'doc_structure_from_name' => '', 'doc_structure_from_email' => '', 'doc_structure_reply_to' => '', 'doc_structure_bcc' => '',
            // Sender of the greetings and campaigns (Ευχές & Αποστολές, v1.33.0).
            'doc_greeting_from_name' => '', 'doc_greeting_from_email' => '', 'doc_greeting_reply_to' => '', 'doc_greeting_bcc' => '',
            // Συντήρηση sites (v1.34.0): sender and message of the updates of a site.
            'doc_maintenance_from_name' => '', 'doc_maintenance_from_email' => '', 'doc_maintenance_reply_to' => '', 'doc_maintenance_bcc' => '',
            'notify_siteupdate_subject' => 'Ενημερώσεις συντήρησης {site} · {period}',
            // Monthly summary: day of the month (0 = only by hand).
            'notify_sitedigest_day' => 1,
            'notify_sitedigest_freq' => 'monthly', 'notify_sitedigest_day2' => 15, 'notify_sitedigest_weekday' => 1,
            'notify_siteupdate_body' => "{greeting},\n\nθα θέλαμε να σας ενημερώσουμε ότι, στο πλαίσιο της υπηρεσίας συντήρησης, πραγματοποιήθηκαν {site_phrase} οι παρακάτω ενημερώσεις (περίοδος: **{period}**):\n\n{updates}\n\nΟι ενημερώσεις βελτιώνουν την ασφάλεια, τη σταθερότητα και τη συμβατότητα {site_of}. Για οποιαδήποτε απορία είμαστε στη διάθεσή σας.\n\nΜε εκτίμηση,\n{company}",
            'doc_invoice_from_name' => '', 'doc_invoice_from_email' => '', 'doc_invoice_reply_to' => '', 'doc_invoice_bcc' => '',
            // Payment reminders of unpaid invoices (v1.31.0).
            'notify_invoice_interval' => 7,
            'notify_invoice_subject' => 'Υπενθύμιση πληρωμής: παραστατικό {invoice_number}',
            'notify_invoice_body' => "{greeting},\n\nσας υπενθυμίζουμε ότι το παραστατικό **{invoice_number}** της {invoice_date}, ποσού **{amount}**, δεν έχει εξοφληθεί ακόμα.\n\n{banks}\n\nΑν έχετε ήδη πραγματοποιήσει την πληρωμή, παρακαλούμε αγνοήστε το παρόν μήνυμα ή ενημερώστε μας για να την καταχωρήσουμε.\n\nΜε εκτίμηση,\n{company}",
            // Name day wishes (v1.32.0): sent on the client's name day, at the send time.
            'notify_nameday_enabled' => 1,
            'notify_nameday_subject' => '🎉 Χρόνια πολλά!',
            'notify_nameday_body' => "{banner}\n\n{greeting},\n\nσήμερα γιορτάζετε και θέλαμε να είμαστε από τους πρώτους που θα σας ευχηθούν **χρόνια πολλά**! 🎂🥳\n\nΝα έχετε υγεία, χαρά και αγάπη, και κάθε σας μέρα να είναι γεμάτη όμορφες στιγμές και επιτυχίες! ✨\n\nΜε τις θερμότερες ευχές,\n{company} 🎈",
            'notify_nameday_image' => '',
            // Colours of the {banner}: background (1 colour, or 2-3 for a gradient) and text.
            'notify_banner_gradient' => 1,
            'notify_banner_bg1' => '#ff5f8f', 'notify_banner_bg2' => '#ff9a3c', 'notify_banner_bg3' => '#ffc93c',
            'notify_banner_text' => '#ffffff',
            'doc_plan_from_name' => '', 'doc_plan_from_email' => '', 'doc_plan_reply_to' => '', 'doc_plan_bcc' => '',
            'notify_reminder_days'   => self::DEFAULT_REMINDER_DAYS,
            'notify_batch_size'      => 20,
            'notify_footer'          => '',
            'notify_vat_rate'        => 24,
            'notify_send_time'       => '09:30',
            'notify_font'            => 'geom',
            'notify_font_outlook'    => 'aptos',
            'notify_group_days'      => 7,
            'notify_renewal_subject' => 'Υπενθύμιση ανανέωσης: {services}',
            'notify_subject_today'   => 'Λήγει σήμερα: {services}',
            'notify_subject_after'   => 'Έληξε: {services} – απαιτείται ανανέωση',
            'notify_intro_single'    => 'Θα θέλαμε να σας ενημερώσουμε ότι η υπηρεσία **{service_full}** {phrase}.',
            'notify_intro_multi'     => 'Θα θέλαμε να σας ενημερώσουμε για τη λήξη των παρακάτω υπηρεσιών σας:',
            'notify_phrase_before'   => 'λήγει στις **{date}**',
            'notify_phrase_today'    => 'λήγει **σήμερα, {date}**',
            'notify_phrase_after'    => 'έληξε στις **{date}**',
            'notify_expired_text'    => 'Η υπηρεσία **{service_full}** έχει λήξει. Αν δεν ανανεωθεί άμεσα, θα διακοπεί και η διακοπή θα επηρεάσει τη λειτουργία του project σας.',
            'notify_renewal_body'    => "{greeting},\n\n{services_status}\n\n{expired_notice}\n\n{price_table}\n\n{banks}\n\n{paid_notice}\n\nΓια να προχωρήσουμε στην ανανέωση, απαντήστε σε αυτό το email ή επικοινωνήστε μαζί μας.\n\nΜε εκτίμηση,\n{company}",
            'notify_report_subject'  => 'Αναφορά συντήρησης {label} – {period}',
            'notify_report_body'     => "{greeting},\n\nΣας αποστέλλουμε την αναφορά συντήρησης για το **{label}** για την περίοδο **{period}**.\n\n{summary}\n\n{updates}\n\nΓια οποιαδήποτε απορία είμαστε στη διάθεσή σας.\n\nΜε εκτίμηση,\n{company}",
        ];
    }

    /** Texts of v1.32.0 that were saved unchanged: replaced by the new (festive) defaults. */
    private const OLD_DEFAULTS = [
        'notify_nameday_subject' => ['Χρόνια πολλά!'],
        'notify_nameday_body' => ["{greeting},\n\nμε την ευκαιρία της ονομαστικής σας εορτής, σας ευχόμαστε **χρόνια πολλά**, με υγεία, χαρά και κάθε επιτυχία!\n\nΜε εκτίμηση,\n{company}"],
    ];

    /* ================================================================ language (v1.39.0) */

    /** Messages queued now were started by hand (from the Dashboard), not by the scheduled task. */
    public static bool $manual = false;

    /** Language of the message being built: 'el' or 'en' (clients with "Επικοινωνία στα αγγλικά"). */
    private static string $lang = 'el';

    /** English texts of the settings ("<key>_en" in the parameters, else these). */
    public const DEFAULTS_EN = [
        'notify_greeting' => 'Dear client',
        'notify_paid_notice' => 'If this service has already been paid, please disregard this message.',
        'notify_paid_notice_multi' => 'If these services have already been paid, please disregard this message.',
        'notify_paid_notice_after' => 'If you have already made the payment, please contact us.',
        'notify_renewal_subject' => 'Renewal reminder: {services}',
        'notify_subject_today' => 'Expires today: {services}',
        'notify_subject_after' => 'Expired: {services} – renewal required',
        'notify_intro_single' => 'We would like to inform you that the service **{service_full}** {phrase}.',
        'notify_intro_multi' => 'We would like to inform you about the expiry of the following services:',
        'notify_phrase_before' => 'expires on **{date}**',
        'notify_phrase_today' => 'expires **today, {date}**',
        'notify_phrase_after' => 'expired on **{date}**',
        'notify_expired_text' => 'The service **{service_full}** has expired. If it is not renewed promptly, it will be suspended, which will affect the operation of your project.',
        'notify_renewal_body' => "{greeting},\n\n{services_status}\n\n{expired_notice}\n\n{price_table}\n\n{banks}\n\n{paid_notice}\n\nTo proceed with the renewal, simply reply to this email or contact us.\n\nKind regards,\n{company}",
        'notify_report_subject' => 'Maintenance report {label} – {period}',
        'notify_report_body' => "{greeting},\n\nPlease find below the maintenance report for **{label}** for the period **{period}**.\n\n{summary}\n\n{updates}\n\nShould you have any questions, we are at your disposal.\n\nKind regards,\n{company}",
        'notify_invoice_subject' => 'Payment reminder: invoice {invoice_number}',
        'notify_invoice_body' => "{greeting},\n\nThis is a friendly reminder that invoice **{invoice_number}** dated {invoice_date}, amounting to **{amount}**, has not been settled yet.\n\n{banks}\n\nIf you have already made the payment, please disregard this message or let us know so that we can record it.\n\nKind regards,\n{company}",
        'notify_nameday_subject' => '🎉 Happy Name Day!',
        'notify_nameday_body' => "{banner}\n\n{greeting},\n\nToday is your name day and we wanted to be among the first to wish you **many happy returns**! 🎂🥳\n\nWishing you health, joy and love, and every day full of beautiful moments and success! ✨\n\nWarm wishes,\n{company} 🎈",
        'notify_siteupdate_subject' => 'Maintenance updates {site} · {period}',
        'notify_siteupdate_body' => "{greeting},\n\nAs part of our maintenance service, the following updates were carried out {site_phrase} (period: **{period}**):\n\n{updates}\n\nThese updates improve the security, stability and compatibility of {site_of}. Should you have any questions, please do not hesitate to contact us.\n\nKind regards,\n{company}",
    ];

    /** Fixed texts of the messages: Greek => English. */
    private const TR = [
        'Διαγραφή από τις ενημερώσεις' => 'Unsubscribe from updates',
        'Υπηρεσία' => 'Service',
        'λήξη' => 'expires',
        'Τύπος' => 'Type', 'Στοιχείο' => 'Item', 'Προηγούμενη έκδοση' => 'Previous version', 'Νέα έκδοση' => 'New version',
        'Οικονομική σύνοψη' => 'Summary of charges', 'Αξία προ ΦΠΑ' => 'Net amount', 'ανανέωση' => 'renewal',
        'Σύνολο προ ΦΠΑ' => 'Net total', 'Φ.Π.Α.' => 'VAT', 'Σύνολο' => 'Total',
        'Τραπεζικοί λογαριασμοί' => 'Bank accounts',
        ' και ' => ' and ',
        'Κόστος ανανέωσης' => 'Renewal cost', 'σύνολο' => 'total',
        'Ημερομηνία' => 'Date', 'Ενημέρωση' => 'Update', 'Plugins & επεκτάσεις' => 'Plugins & extensions', 'Πλατφόρμα - CMS: ' => 'Platform - CMS: ',
        'ενημέρωση' => 'update', 'ενημερώσεις' => 'updates', 'ιστοσελίδες' => 'websites', 'σε' => 'on', 'ημερομηνίες' => 'dates',
        'ιστοσελίδες με τις ίδιες ενημερώσεις' => 'websites with the same updates',
        'Χρόνια Πολλά!' => 'Happy Name Day!', 'Χαρούμενη γιορτή, γεμάτη χαμόγελα! 🌟' => 'A joyful celebration full of smiles! 🌟',
        '🌸 Υγεία' => '🌸 Health', '💛 Χαρά' => '💛 Joy', '❤️ Αγάπη' => '❤️ Love', '⭐ Επιτυχία' => '⭐ Success',
    ];

    /**
     * Posted "<key>_en" fields of $keys => values to save; the default translation (or empty) is
     * saved as '' so that it follows the defaults.
     */
    public static function englishValues(array $keys): array
    {
        $post = \Joomla\CMS\Factory::getApplication()->getInput()->post;
        $out = [];
        foreach ($keys as $key) {
            if (!isset(self::DEFAULTS_EN[$key]) || !$post->exists($key . '_en')) continue;
            $v = trim(str_replace(["\r\n", "\r"], "\n", (string) $post->get($key . '_en', '', 'raw')));
            $v = mb_substr($v, 0, 20000);
            $out[$key . '_en'] = $v === trim(self::DEFAULTS_EN[$key]) ? '' : $v;
        }
        return $out;
    }

    /** Sets the language from a client (lang 'en' = English) and returns the previous one. */
    public static function useLang($client): string
    {
        $prev = self::$lang;
        $l = is_object($client) ? (string) ($client->lang ?? 'el') : (string) $client;
        self::$lang = $l === 'en' ? 'en' : 'el';
        return $prev;
    }

    /** A service with the English name / text of the catalogue in English messages. */
    public static function localized(object $s): object
    {
        if (self::$lang !== 'en') return $s;
        $s = clone $s;
        if (trim((string) ($s->service_name_en ?? '')) !== '') $s->service_name = $s->service_name_en;
        $s->catalog_expired_text = (string) ($s->catalog_expired_text_en ?? '');
        return $s;
    }

    public static function lang(): string
    {
        return self::$lang;
    }

    public static function en(): bool
    {
        return self::$lang === 'en';
    }

    /** A fixed text in the language of the message. */
    public static function t(string $gr): string
    {
        return self::$lang === 'en' && isset(self::TR[$gr]) ? self::TR[$gr] : $gr;
    }

    public static function setting(string $key)
    {
        // English messages: the English version of the text ("<key>_en"), else its English default.
        if (self::$lang === 'en' && isset(self::DEFAULTS_EN[$key])) {
            $en = ComponentHelper::getParams('com_supportplans')->get($key . '_en', null);
            return is_string($en) && trim($en) !== '' ? $en : self::DEFAULTS_EN[$key];
        }
        $value = ComponentHelper::getParams('com_supportplans')->get($key, null);
        if (isset(self::OLD_DEFAULTS[$key]) && is_string($value) && in_array(str_replace("\r\n", "\n", trim($value)), self::OLD_DEFAULTS[$key], true)) {
            $value = '';
        }
        $defaults = self::defaults();
        if (($value === null || $value === '') && isset($defaults[$key])) {
            return $defaults[$key];
        }
        return $value;
    }

    /** Offsets in days before expiry (negative = after), unique, descending. */
    public static function parseDays(?string $raw): array
    {
        $days = [];
        foreach (preg_split('/[\s,;]+/', (string) $raw) as $part) {
            if (preg_match('/^-?\d+$/', $part) && (int) $part <= 365 && (int) $part >= -90) {
                $days[] = (int) $part;
            }
        }
        $days = array_values(array_unique($days));
        rsort($days);
        return $days;
    }

    /** Effective reminder days of a client service: its own, else the catalogue's, else the global setting. */
    public static function reminderDays(object $service): array
    {
        foreach ([$service->reminder_days ?? '', $service->catalog_reminder_days ?? '', (string) self::setting('notify_reminder_days')] as $raw) {
            if (trim((string) $raw) !== '') {
                return self::parseDays($raw);
            }
        }
        return [];
    }

    /* ================================================================ dates & formatting */

    public static function tz(): \DateTimeZone
    {
        // The time zone of the Dashboard (Ρυθμίσεις email), else the one of Joomla.
        $own = trim((string) ComponentHelper::getParams('com_supportplans')->get('notify_timezone', ''));
        if ($own !== '' && in_array($own, \DateTimeZone::listIdentifiers(), true)) {
            return new \DateTimeZone($own);
        }
        return self::joomlaTz();
    }

    /** Time zone of the Joomla site (Global configuration → Server). */
    public static function joomlaTz(): \DateTimeZone
    {
        try {
            return new \DateTimeZone((string) Factory::getApplication()->get('offset', 'UTC') ?: 'UTC');
        } catch (\Throwable $e) {
            return new \DateTimeZone('UTC');
        }
    }

    public static function today(): string
    {
        return (new \DateTimeImmutable('now', self::tz()))->format('Y-m-d');
    }

    /** UTC timestamp for the database (Joomla convention). */
    public static function now(int $plusSeconds = 0): string
    {
        return gmdate('Y-m-d H:i:s', time() + $plusSeconds);
    }

    public static function daysUntil(?string $ymd): ?int
    {
        $b = self::date($ymd);
        if (!$b) {
            return null;
        }
        $diff = (new \DateTimeImmutable(self::today(), self::tz()))->diff($b);
        return $diff->invert ? -$diff->days : $diff->days;
    }

    public static function date(?string $ymd): ?\DateTimeImmutable
    {
        if (!$ymd || strpos($ymd, '0000') === 0) {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($ymd, 0, 10), self::tz());
        return $d ?: null;
    }

    public static function addDays(string $ymd, int $days): string
    {
        $d = self::date($ymd);
        return $d ? $d->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d') : $ymd;
    }

    public static function addMonths(string $ymd, int $months): string
    {
        $d = self::date($ymd);
        if (!$d) {
            return $ymd;
        }
        // 31/01 + 1 month = 28/02 (not 03/03).
        $target = $d->modify('first day of +' . $months . ' months');
        $day = min((int) $d->format('j'), (int) $target->format('t'));
        return $target->setDate((int) $target->format('Y'), (int) $target->format('n'), $day)->format('Y-m-d');
    }

    /** Accepts Y-m-d, d/m/Y, d-m-Y, d.m.Y; returns Y-m-d or ''. */
    public static function parseDate($value): string
    {
        $value = trim((string) $value);
        foreach (['!Y-m-d', '!d/m/Y', '!d-m-Y', '!d.m.Y'] as $fmt) {
            $d = \DateTimeImmutable::createFromFormat($fmt, $value);
            $err = \DateTimeImmutable::getLastErrors();
            if ($d && (!$err || (!$err['warning_count'] && !$err['error_count']))) {
                return $d->format('Y-m-d');
            }
        }
        return '';
    }

    public static function dateGr(?string $ymd): string
    {
        $d = self::date($ymd);
        return $d ? $d->format('d/m/Y') : '—';
    }

    /** UTC database datetime shown in the site timezone. */
    public static function datetimeGr(?string $utc): string
    {
        if (!$utc || strpos($utc, '0000') === 0) {
            return '—';
        }
        try {
            return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(self::tz())->format('d/m/Y H:i');
        } catch (\Throwable $e) {
            return '—';
        }
    }

    public static function money($value): string
    {
        if ($value === null || $value === '') return '';
        return self::$lang === 'en' ? '€' . number_format((float) $value, 2, '.', ',') : number_format((float) $value, 2, ',', '.') . ' €';
    }

    public static function durationLabel(int $months): string
    {
        if (self::$lang === 'en') {
            if ($months === 12) return '1 year';
            if ($months > 12 && $months % 12 === 0) return ($months / 12) . ' years';
            return $months === 1 ? '1 month' : $months . ' months';
        }
        if ($months === 12) return '1 έτος';
        if ($months > 12 && $months % 12 === 0) return ($months / 12) . ' έτη';
        return $months === 1 ? '1 μήνας' : $months . ' μήνες';
    }

    public static function expiryPhrase(int $days): string
    {
        if (self::$lang === 'en') {
            if ($days > 1) return 'expires in ' . $days . ' days';
            if ($days === 1) return 'expires tomorrow';
            if ($days === 0) return 'expires today';
            if ($days === -1) return 'expired yesterday';
            return 'expired ' . abs($days) . ' days ago';
        }
        if ($days > 1) return 'λήγει σε ' . $days . ' ημέρες';
        if ($days === 1) return 'λήγει αύριο';
        if ($days === 0) return 'λήγει σήμερα';
        if ($days === -1) return 'έληξε χθες';
        return 'έληξε πριν από ' . abs($days) . ' ημέρες';
    }

    public static function clientLabel(object $c, string $prefix = ''): string
    {
        $name = trim((string) ($c->{$prefix . 'name'} ?? ''));
        $company = trim((string) ($c->{$prefix . 'company'} ?? ''));
        if ($name !== '' && $company !== '') return $name . ' (' . $company . ')';
        return $name !== '' ? $name : ($company !== '' ? $company : (string) ($c->{$prefix . 'email'} ?? ''));
    }

    /* ================================================================ data access */

    private static function db()
    {
        return Factory::getContainer()->get('DatabaseDriver');
    }

    public static function client(int $id): ?object
    {
        $db = self::db();
        return $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName(self::T_CLIENTS))->where('id=' . $id))->loadObject() ?: null;
    }

    public static function clientByEmail(string $email): ?object
    {
        $db = self::db();
        return $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName(self::T_CLIENTS))
            ->where($db->quoteName('email') . '=' . $db->quote($email)))->loadObject() ?: null;
    }

    public static function clients(string $search = '', string $status = ''): array
    {
        $db = self::db();
        $q = $db->getQuery(true)
            ->select('c.*, (SELECT COUNT(*) FROM ' . $db->quoteName(self::T_SERVICES) . " s WHERE s.client_id=c.id AND s.status='active') AS active_services")
            ->from($db->quoteName(self::T_CLIENTS, 'c'))->order('c.name ASC, c.company ASC');
        if ($search !== '') {
            $like = $db->quote('%' . $db->escape($search, true) . '%', false);
            $q->where('(c.name LIKE ' . $like . ' OR c.company LIKE ' . $like . ' OR c.email LIKE ' . $like . ')');
        }
        if (isset(self::CLIENT_STATUSES[$status])) {
            $q->where('c.status=' . $db->quote($status));
        }
        return $db->setQuery($q)->loadObjectList();
    }

    public static function catalog(bool $publishedOnly = false): array
    {
        $db = self::db();
        $q = $db->getQuery(true)
            ->select('k.*, (SELECT COUNT(*) FROM ' . $db->quoteName(self::T_SERVICES) . " s WHERE s.catalog_id=k.id AND s.status='active') AS active_count")
            ->from($db->quoteName(self::T_CATALOG, 'k'))->order('k.ordering ASC, k.name ASC');
        if ($publishedOnly) {
            $q->where('k.published=1');
        }
        return $db->setQuery($q)->loadObjectList();
    }

    public static function catalogItem(int $id): ?object
    {
        $db = self::db();
        return $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName(self::T_CATALOG))->where('id=' . $id))->loadObject() ?: null;
    }

    private static function servicesQuery()
    {
        $db = self::db();
        return $db->getQuery(true)
            ->select('s.*, k.name AS service_name, k.reminder_days AS catalog_reminder_days, k.expired_text AS catalog_expired_text, k.name_en AS service_name_en, k.expired_text_en AS catalog_expired_text_en, c.name AS client_name, c.company AS client_company, c.email AS client_email, c.status AS client_status, c.salutation AS client_salutation')
            // Last "Πληρώθηκε" of the service, so the lists can show that the expiry was moved by a payment.
            ->select('(SELECT r.paid_on FROM ' . $db->quoteName(self::T_RENEWALS) . ' r WHERE r.service_id=s.id ORDER BY r.id DESC LIMIT 1) AS last_paid_on')
            ->select('(SELECT r.old_expiry FROM ' . $db->quoteName(self::T_RENEWALS) . ' r WHERE r.service_id=s.id ORDER BY r.id DESC LIMIT 1) AS last_old_expiry')
            ->select('(SELECT r.new_expiry FROM ' . $db->quoteName(self::T_RENEWALS) . ' r WHERE r.service_id=s.id ORDER BY r.id DESC LIMIT 1) AS last_new_expiry')
            ->from($db->quoteName(self::T_SERVICES, 's'))
            ->join('LEFT', $db->quoteName(self::T_CATALOG, 'k') . ' ON k.id=s.catalog_id')
            ->join('INNER', $db->quoteName(self::T_CLIENTS, 'c') . ' ON c.id=s.client_id');
    }

    public static function service(int $id): ?object
    {
        $db = self::db();
        return $db->setQuery(self::servicesQuery()->where('s.id=' . $id))->loadObject() ?: null;
    }

    /** Filters: client_id, catalog_id, status, expiring (days), search. */
    public static function services(array $f = []): array
    {
        $db = self::db();
        $q = self::servicesQuery()->order('s.expiry_date IS NULL, s.expiry_date ASC, c.name ASC');
        if (!empty($f['client_id'])) $q->where('s.client_id=' . (int) $f['client_id']);
        if (!empty($f['catalog_id'])) $q->where('s.catalog_id=' . (int) $f['catalog_id']);
        if (!empty($f['status']) && isset(self::SERVICE_STATUSES[$f['status']])) $q->where('s.status=' . $db->quote($f['status']));
        if (isset($f['expiring']) && $f['expiring'] !== '') {
            $q->where('s.expiry_date IS NOT NULL AND s.expiry_date<=' . $db->quote(self::addDays(self::today(), (int) $f['expiring'])));
        }
        if (!empty($f['search'])) {
            $like = $db->quote('%' . $db->escape($f['search'], true) . '%', false);
            $q->where('(s.label LIKE ' . $like . ' OR k.name LIKE ' . $like . ' OR c.name LIKE ' . $like . ' OR c.company LIKE ' . $like . ' OR c.email LIKE ' . $like . ')');
        }
        return $db->setQuery($q)->loadObjectList();
    }

    public static function report(int $id): ?object
    {
        $db = self::db();
        return $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName(self::T_REPORTS))->where('id=' . $id))->loadObject() ?: null;
    }

    public static function reports(): array
    {
        $db = self::db();
        $q = $db->getQuery(true)
            ->select('r.*, s.label AS service_label, k.name AS service_name, c.name AS client_name, c.company AS client_company, c.email AS client_email')
            ->from($db->quoteName(self::T_REPORTS, 'r'))
            ->join('INNER', $db->quoteName(self::T_SERVICES, 's') . ' ON s.id=r.client_service_id')
            ->join('LEFT', $db->quoteName(self::T_CATALOG, 'k') . ' ON k.id=s.catalog_id')
            ->join('INNER', $db->quoteName(self::T_CLIENTS, 'c') . ' ON c.id=s.client_id')
            ->order('r.created DESC');
        return $db->setQuery($q, 0, 500)->loadObjectList();
    }

    public static function campaign(int $id): ?object
    {
        $db = self::db();
        return $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName(self::T_CAMPAIGNS))->where('id=' . $id))->loadObject() ?: null;
    }

    public static function campaigns(): array
    {
        $db = self::db();
        $m = $db->quoteName(self::T_MESSAGES);
        $q = $db->getQuery(true)
            ->select("k.*, (SELECT COUNT(*) FROM $m WHERE campaign_id=k.id AND status='sent') AS sent_count, (SELECT COUNT(*) FROM $m WHERE campaign_id=k.id AND status='failed') AS failed_count")
            ->from($db->quoteName(self::T_CAMPAIGNS, 'k'))->order('k.created DESC');
        return $db->setQuery($q, 0, 500)->loadObjectList();
    }

    /** Client ids for a campaign audience: active and not unsubscribed. */
    public static function audience(array $aud): array
    {
        $db = self::db();
        $q = $db->getQuery(true)->select('c.id')->from($db->quoteName(self::T_CLIENTS, 'c'))
            ->where("c.status='active'")->where('c.unsubscribed_at IS NULL');
        $mode = $aud['mode'] ?? 'all';
        if ($mode === 'catalog') {
            $ids = array_values(array_filter(array_map('intval', (array) ($aud['catalog'] ?? []))));
            if (!$ids) return [];
            $q->where('EXISTS (SELECT 1 FROM ' . $db->quoteName(self::T_SERVICES) . " s WHERE s.client_id=c.id AND s.status='active' AND s.catalog_id IN (" . implode(',', $ids) . '))');
        } elseif ($mode === 'clients') {
            $ids = array_values(array_filter(array_map('intval', (array) ($aud['clients'] ?? []))));
            if (!$ids) return [];
            $q->where('c.id IN (' . implode(',', $ids) . ')');
        }
        return array_map('intval', $db->setQuery($q)->loadColumn());
    }

    public static function message(int $id): ?object
    {
        $db = self::db();
        return $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName(self::T_MESSAGES))->where('id=' . $id))->loadObject() ?: null;
    }

    public static function messageByRef(string $ref): ?object
    {
        $db = self::db();
        return $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName(self::T_MESSAGES))->where($db->quoteName('ref') . '=' . $db->quote($ref)))->loadObject() ?: null;
    }

    public static function messages(array $f, int $page = 1, int $perPage = 50): array
    {
        $db = self::db();
        $q = $db->getQuery(true)->from($db->quoteName(self::T_MESSAGES, 'm'))
            ->join('LEFT', $db->quoteName(self::T_CLIENTS, 'c') . ' ON c.id=m.client_id');
        if (!empty($f['kind']) && isset(self::KINDS[$f['kind']])) $q->where('m.kind=' . $db->quote($f['kind']));
        if (!empty($f['status']) && isset(self::MESSAGE_STATUSES[$f['status']])) $q->where('m.status=' . $db->quote($f['status']));
        if (!empty($f['client_id'])) $q->where('m.client_id=' . (int) $f['client_id']);
        if (!empty($f['campaign_id'])) $q->where('m.campaign_id=' . (int) $f['campaign_id']);
        if (!empty($f['year'])) $q->where('YEAR(m.created)=' . (int) $f['year']);
        $count = clone $q;
        $total = (int) $db->setQuery($count->select('COUNT(*)'))->loadResult();
        $q->select('m.id, m.client_id, m.kind, m.to_email, m.subject, m.status, m.attempts, m.last_error, m.created, m.scheduled, m.sent, c.name AS client_name')
            ->order('m.id DESC');
        $rows = $db->setQuery($q, ($page - 1) * $perPage, $perPage)->loadObjectList();
        return [$rows, $total];
    }

    public static function messageCounts(): array
    {
        $db = self::db();
        $out = array_fill_keys(array_keys(self::MESSAGE_STATUSES), 0);
        $q = $db->getQuery(true)->select('status, COUNT(*) AS n')->from($db->quoteName(self::T_MESSAGES))->group('status');
        foreach ($db->setQuery($q)->loadObjectList() as $r) {
            $out[$r->status] = (int) $r->n;
        }
        return $out;
    }

    /** Deletes a client with services, reports and messages (also used by privacy erasure). */
    public static function deleteClient(int $id): void
    {
        $db = self::db();
        $sids = $db->setQuery($db->getQuery(true)->select('id')->from($db->quoteName(self::T_SERVICES))->where('client_id=' . $id))->loadColumn();
        if ($sids) {
            $db->setQuery($db->getQuery(true)->delete($db->quoteName(self::T_REPORTS))->where('client_service_id IN (' . implode(',', array_map('intval', $sids)) . ')'))->execute();
        }
        foreach ([self::T_SERVICES, self::T_MESSAGES, self::T_RENEWALS] as $t) {
            $db->setQuery($db->getQuery(true)->delete($db->quoteName($t))->where('client_id=' . $id))->execute();
        }
        foreach ($db->setQuery($db->getQuery(true)->select('id')->from($db->quoteName(Sites::T_SITES))->where('client_id=' . $id))->loadColumn() as $siteId) {
            Sites::deleteSite((int) $siteId);
        }
        $db->setQuery($db->getQuery(true)->delete($db->quoteName(self::T_CLIENTS))->where('id=' . $id))->execute();
    }

    /** Expiry after one more period (from the current expiry, or today when there is none). */
    public static function nextExpiry(object $s): string
    {
        return self::addMonths($s->expiry_date ?: self::today(), max(1, (int) $s->duration_months));
    }

    public const SUMMARY_PERIODS = ['month' => 'Τρέχων μήνας', '30' => '30 ημέρες', '60' => '60 ημέρες', '90' => '90 ημέρες', 'year' => 'Τρέχον έτος', 'custom' => 'Επιλογή ημερομηνιών'];

    /** [[paid from, to], [due from, to]] of a summary period (see summary()). */
    public static function summaryRanges(string $period, string $from = '', string $to = ''): array
    {
        $today = self::today();
        $tz = self::tz();
        $now = new \DateTimeImmutable($today, $tz);
        if ($period === 'custom' && self::parseDate($from) !== '' && self::parseDate($to) !== '') {
            [$a, $b] = [self::parseDate($from), self::parseDate($to)];
            if ($a > $b) [$a, $b] = [$b, $a];
            $paid = [$a, min($b, $today)];
            $due = [max($a, $today), $b];
        } elseif (ctype_digit($period)) {
            $n = max(1, min(365, (int) $period));
            $paid = [$now->modify('-' . ($n - 1) . ' days')->format('Y-m-d'), $today];
            $due = [$today, $now->modify('+' . $n . ' days')->format('Y-m-d')];
        } elseif ($period === 'year') {
            $paid = [$now->format('Y') . '-01-01', $today];
            $due = [$today, $now->format('Y') . '-12-31'];
        } else {
            $paid = [$now->format('Y-m-01'), $today];
            $due = [$today, $now->format('Y-m-t')];
        }
        return [$paid, $due];
    }

    /**
     * Detailed rows of a summary period, for the export (Excel / Pdf):
     * paid: payments; due: services expiring in the period; overdue: expired, not paid.
     */
    public static function summaryRows(string $period, string $from = '', string $to = ''): array
    {
        $today = self::today();
        [$paid, $due] = self::summaryRanges($period, $from, $to);
        $db = self::db();
        $vat = 1 + self::vatRate() / 100;
        $out = ['paidRange' => $paid, 'dueRange' => $due, 'paid' => [], 'due' => [], 'overdue' => []];
        if ($paid[0] <= $paid[1]) {
            $q = $db->getQuery(true)->select('r.paid_on, r.old_expiry, r.new_expiry, r.amount, r.note, COALESCE(s.price, k.price) AS price, s.label, k.name AS service_name, c.name AS client_name, c.company AS client_company, c.email AS client_email')
                ->from($db->quoteName(self::T_RENEWALS, 'r'))
                ->leftJoin($db->quoteName(self::T_SERVICES, 's') . ' ON s.id = r.service_id')
                ->leftJoin($db->quoteName(self::T_CATALOG, 'k') . ' ON k.id = s.catalog_id')
                ->leftJoin($db->quoteName(self::T_CLIENTS, 'c') . ' ON c.id = r.client_id')
                ->where('r.paid_on >= ' . $db->quote($paid[0]))->where('r.paid_on <= ' . $db->quote($paid[1]))->where('r.complimentary = 0')->order('r.paid_on ASC, r.id ASC');
            foreach ($db->setQuery($q)->loadObjectList() as $r) {
                $r->gross = $r->amount !== null ? (float) $r->amount : round((float) $r->price * $vat, 2);
                $out['paid'][] = $r;
            }
        }
        $q = $db->getQuery(true)->select('s.id, s.expiry_date, s.label, s.duration_months, COALESCE(s.price, k.price) AS price, k.name AS service_name, c.name AS client_name, c.company AS client_company, c.email AS client_email')
            ->from($db->quoteName(self::T_SERVICES, 's'))
            ->leftJoin($db->quoteName(self::T_CATALOG, 'k') . ' ON k.id = s.catalog_id')
            ->leftJoin($db->quoteName(self::T_CLIENTS, 'c') . ' ON c.id = s.client_id')
            ->where("s.status = 'active'")->where("(c.status IS NULL OR c.status = 'active')")->where('s.expiry_date IS NOT NULL')
            ->where('s.expiry_date <= ' . $db->quote(max($due[1], $today)))->order('s.expiry_date ASC, c.name ASC');
        foreach ($db->setQuery($q)->loadObjectList() as $r) {
            $r->net = (float) $r->price;
            $r->gross = round($r->net * $vat, 2);
            if ((string) $r->expiry_date < $today) {
                $r->days = -(int) self::daysUntil($r->expiry_date);
                $out['overdue'][] = $r;
            } elseif ((string) $r->expiry_date >= $due[0] && (string) $r->expiry_date <= $due[1]) {
                $out['due'][] = $r;
            }
        }
        return $out;
    }

    /**
     * Summary of the renewals for a period:
     *  - paid:    payments recorded ("Πληρώθηκε") in the period up to today (amount with VAT; an
     *             empty amount counts as the service price with VAT);
     *  - due:     active services expiring from today to the end of the period (to be paid);
     *  - overdue: active services already expired (not paid), whatever the period.
     * Month / year: from the 1st to the end; N days: the last N days (paid) and the next N days (due).
     */
    public static function summary(string $period, string $from = '', string $to = ''): array
    {
        $today = self::today();
        [$paid, $due] = self::summaryRanges($period, $from, $to);
        $db = self::db();
        $vat = 1 + self::vatRate() / 100;
        $out = ['paid' => ['from' => $paid[0], 'to' => $paid[1], 'count' => 0, 'gross' => 0.0],
            'due' => ['from' => $due[0], 'to' => $due[1], 'count' => 0, 'net' => 0.0, 'gross' => 0.0, 'by' => []],
            'overdue' => ['count' => 0, 'net' => 0.0, 'gross' => 0.0]];
        if ($paid[0] <= $paid[1]) {
            $q = $db->getQuery(true)->select('r.amount, COALESCE(s.price, k.price) AS price')
                ->from($db->quoteName(self::T_RENEWALS, 'r'))
                ->leftJoin($db->quoteName(self::T_SERVICES, 's') . ' ON s.id = r.service_id')
                ->leftJoin($db->quoteName(self::T_CATALOG, 'k') . ' ON k.id = s.catalog_id')
                ->where('r.paid_on >= ' . $db->quote($paid[0]))->where('r.paid_on <= ' . $db->quote($paid[1]))
                // A complimentary renewal (Παραχώρηση) is neither income nor loss.
                ->where('r.complimentary = 0');
            foreach ($db->setQuery($q)->loadObjectList() as $r) {
                $out['paid']['count']++;
                $out['paid']['gross'] += $r->amount !== null ? (float) $r->amount : round((float) $r->price * $vat, 2);
            }
        }
        $q = $db->getQuery(true)->select('s.expiry_date, COALESCE(s.price, k.price) AS price, k.name AS service_name')
            ->from($db->quoteName(self::T_SERVICES, 's'))
            ->leftJoin($db->quoteName(self::T_CATALOG, 'k') . ' ON k.id = s.catalog_id')
            ->leftJoin($db->quoteName(self::T_CLIENTS, 'c') . ' ON c.id = s.client_id')
            ->where("s.status = 'active'")->where("(c.status IS NULL OR c.status = 'active')")->where('s.expiry_date IS NOT NULL')
            ->where('s.expiry_date <= ' . $db->quote(max($due[1], $today)));
        foreach ($db->setQuery($q)->loadObjectList() as $r) {
            $net = (float) $r->price;
            if ((string) $r->expiry_date < $today) {
                $out['overdue']['count']++;
                $out['overdue']['net'] += $net;
            } elseif ((string) $r->expiry_date >= $due[0] && (string) $r->expiry_date <= $due[1]) {
                $out['due']['count']++;
                $out['due']['net'] += $net;
                $name = (string) ($r->service_name ?: '—');
                $out['due']['by'][$name] = ($out['due']['by'][$name] ?? [0, 0.0]);
                $out['due']['by'][$name][0]++;
                $out['due']['by'][$name][1] += $net;
            }
        }
        $out['due']['gross'] = round($out['due']['net'] * $vat, 2);
        $out['overdue']['gross'] = round($out['overdue']['net'] * $vat, 2);
        uasort($out['due']['by'], static fn($a, $b) => $b[1] <=> $a[1]);
        return $out;
    }

    /**
     * "Πληρώθηκε": records the payment, moves the expiry (by default one period after the
     * current expiry, also when it was paid late), reactivates the service and cancels every
     * queued reminder for it. No further reminders go out until the new expiry approaches.
     */
    public static function renew(int $id, ?string $newExpiry = null, ?string $paidOn = null, ?float $amount = null, string $note = '', bool $complimentary = false): ?string
    {
        $s = self::service($id);
        if (!$s) {
            return null;
        }
        $db = self::db();
        $new = $newExpiry ?: self::nextExpiry($s);
        $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_SERVICES))
            ->set(['expiry_date=' . $db->quote($new), "status='active'", 'modified=' . $db->quote(self::now())])->where('id=' . $id))->execute();
        $row = (object) [
            'service_id' => $id, 'client_id' => (int) $s->client_id, 'old_expiry' => $s->expiry_date ?: null, 'old_status' => (string) $s->status, 'new_expiry' => $new,
            'paid_on' => $paidOn ?: self::today(), 'amount' => $complimentary ? 0.0 : $amount, 'note' => mb_substr($note, 0, 1000), 'created' => self::now(),
            'complimentary' => $complimentary ? 1 : 0,
            'created_by' => (int) Factory::getApplication()->getSession()->get('supportplans.auth.user_id', 0),
        ];
        try {
            $db->insertObject(self::T_RENEWALS, $row);
        } catch (\Throwable $e) {
            // History table missing before the update finished: the renewal itself still counts.
        }
        self::cancelQueuedRenewals($id, 'Ο πελάτης πλήρωσε / η υπηρεσία ανανεώθηκε.');
        return $new;
    }

    /**
     * Undoes a payment ("Πληρώθηκε" by mistake): the service gets back its previous expiry and
     * status and the entry leaves the history. Only the latest payment of a service, and only while
     * its expiry is still the one that payment set. Reminders already sent for the old expiry are
     * not sent again; the next run queues the one that is due, if any.
     * Returns '' on success, else the reason.
     */
    public static function undoRenewal(int $renewalId): string
    {
        $db = self::db();
        $r = $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName(self::T_RENEWALS))->where('id=' . $renewalId))->loadObject();
        if (!$r) {
            return 'Η πληρωμή δεν βρέθηκε.';
        }
        $latest = (int) $db->setQuery($db->getQuery(true)->select('MAX(id)')->from($db->quoteName(self::T_RENEWALS))->where('service_id=' . (int) $r->service_id))->loadResult();
        if ($latest !== (int) $r->id) {
            return 'Αναιρείται μόνο η τελευταία πληρωμή της υπηρεσίας.';
        }
        $s = self::service((int) $r->service_id);
        if (!$s) {
            return 'Η υπηρεσία δεν υπάρχει πλέον.';
        }
        if ((string) $s->expiry_date !== (string) $r->new_expiry) {
            return 'Η λήξη της υπηρεσίας άλλαξε μετά την πληρωμή (' . self::dateGr($s->expiry_date) . '): διορθώστε την από τη φόρμα της υπηρεσίας.';
        }
        $status = isset(self::SERVICE_STATUSES[$r->old_status ?? '']) ? $r->old_status : 'active';
        $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_SERVICES))
            ->set(['expiry_date=' . ($r->old_expiry ? $db->quote($r->old_expiry) : 'NULL'), 'status=' . $db->quote($status), 'modified=' . $db->quote(self::now())])
            ->where('id=' . (int) $r->service_id))->execute();
        $db->setQuery($db->getQuery(true)->delete($db->quoteName(self::T_RENEWALS))->where('id=' . (int) $r->id))->execute();
        // Anything queued meanwhile for the new expiry is stale now.
        self::cancelQueuedRenewals((int) $r->service_id, 'Η πληρωμή αναιρέθηκε.');
        return '';
    }

    /** Recent payments of a client's services (newest first), with the service name. */
    public static function clientRenewals(int $clientId, int $limit = 15): array
    {
        $db = self::db();
        try {
            $q = $db->getQuery(true)->select('r.*, s.label, k.name AS service_name, s.expiry_date AS current_expiry, COALESCE(s.price, k.price) AS price')
                ->select('(SELECT MAX(r2.id) FROM ' . $db->quoteName(self::T_RENEWALS) . ' r2 WHERE r2.service_id=r.service_id) AS latest_id')
                ->from($db->quoteName(self::T_RENEWALS, 'r'))
                ->join('INNER', $db->quoteName(self::T_SERVICES, 's') . ' ON s.id=r.service_id')
                ->join('LEFT', $db->quoteName(self::T_CATALOG, 'k') . ' ON k.id=s.catalog_id')
                ->where('r.client_id=' . $clientId)->order('r.id DESC');
            return $db->setQuery($q, 0, $limit)->loadObjectList();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Totals of the client card: active / paused services, yearly value of the active ones (net),
     * payments (with VAT; a complimentary renewal is not a payment), renewals, paid invoices.
     */
    public static function clientStats(object $client, array $services): array
    {
        $vat = 1 + self::vatRate() / 100;
        $st = ['active' => 0, 'paused' => 0, 'ended' => 0, 'yearly' => 0.0, 'paid' => 0.0, 'renewals' => 0, 'complimentary' => 0, 'invoices' => 0, 'invoices_paid' => 0.0, 'invoices_open' => 0.0, 'first' => ''];
        foreach ($services as $s) {
            if ($s->status === 'active' || $s->status === 'suspended') {
                $st['active']++;
                $months = max(1, (int) $s->duration_months);
                $st['yearly'] += (float) $s->price * 12 / $months;
            } elseif ($s->status === 'paused') {
                $st['paused']++;
            } else {
                $st['ended']++;
            }
        }
        foreach (self::clientRenewals((int) $client->id, 5000) as $r) {
            if (!empty($r->complimentary)) {
                $st['complimentary']++;
                continue;
            }
            $st['renewals']++;
            $st['paid'] += $r->amount !== null ? (float) $r->amount : round((float) $r->price * $vat, 2);
            if ($st['first'] === '' || (string) $r->paid_on < $st['first']) $st['first'] = (string) $r->paid_on;
        }
        foreach (self::clientInvoices($client) as $i) {
            $st['invoices']++;
            if ($i->status === 'paid') $st['invoices_paid'] += (float) $i->amount;
            else $st['invoices_open'] += (float) $i->amount;
        }
        return $st;
    }

    /** Invoices of the payment reminders of a client (by client or e-mail). */
    public static function clientInvoices(object $client): array
    {
        $db = self::db();
        try {
            return $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName(self::T_INVOICES))
                ->where('(client_id=' . (int) $client->id . ' OR LOWER(email)=' . $db->quote(strtolower((string) $client->email)) . ')')
                ->order('invoice_date DESC, id DESC'))->loadObjectList();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** True when a payment can still be undone (latest of its service, expiry unchanged). */
    public static function canUndo(object $r, ?string $currentExpiry): bool
    {
        return isset($r->latest_id) ? (int) $r->latest_id === (int) $r->id && (string) $currentExpiry === (string) $r->new_expiry : false;
    }

    public static function renewals(int $serviceId): array
    {
        $db = self::db();
        try {
            $rows = $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName(self::T_RENEWALS))->where('service_id=' . $serviceId)->order('id DESC'))->loadObjectList();
            foreach ($rows as $row) {
                $row->latest_id = (int) $rows[0]->id;
            }
            return $rows;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Cancels queued renewal reminders that include a client service (also combined ones) and
     * frees their markers, so the next run rebuilds the reminder for the remaining services.
     */
    public static function cancelQueuedRenewals(int $serviceId, string $reason): void
    {
        $db = self::db();
        $ids = $db->setQuery($db->getQuery(true)->select('id')->from($db->quoteName(self::T_MESSAGES))
            ->where("kind='renewal'")->where("status='queued'")
            ->where('(service_id=' . $serviceId . ' OR CONCAT(' . $db->quote(',') . ', service_ids) LIKE ' . $db->quote('%,' . $serviceId . ':%') . ')'))->loadColumn();
        foreach ($ids as $mid) {
            self::cancelRenewal((int) $mid, $reason);
        }
    }

    private static function cancelRenewal(int $messageId, string $reason): void
    {
        $db = self::db();
        $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_MESSAGES))
            ->set(["status='cancelled'", 'last_error=' . $db->quote($reason)])->where('id=' . $messageId)->where("status IN ('queued','sending')"))->execute();
        $db->setQuery($db->getQuery(true)->delete($db->quoteName(self::T_SENT))->where('message_id=' . $messageId))->execute();
    }

    /* ================================================================ unsubscribe */

    public static function unsubscribeToken(object $client): string
    {
        $secret = (string) Factory::getApplication()->get('secret', '');
        return substr(hash_hmac('sha256', 'supportplans-unsub|' . (int) $client->id . '|' . strtolower((string) $client->email), $secret), 0, 40);
    }

    public static function verifyUnsubscribe(?object $client, string $token): bool
    {
        return $client && preg_match('/^[a-f0-9]{40}$/', $token) && hash_equals(self::unsubscribeToken($client), $token);
    }

    /**
     * Public site URL. A cron run from the command line does not know the domain, so the
     * last URL seen by the Service Hub is remembered (notify_site_root) and used there.
     */
    public static function siteRoot(): string
    {
        $app = Factory::getApplication();
        $cli = method_exists($app, 'isClient') && $app->isClient('cli');
        $saved = (string) ComponentHelper::getParams('com_supportplans')->get('notify_site_root', '');
        if ($cli && $saved !== '') {
            return rtrim($saved, '/') . '/';
        }
        try {
            return rtrim(Uri::root(), '/') . '/';
        } catch (\Throwable $e) {
            return $saved !== '' ? rtrim($saved, '/') . '/' : '/';
        }
    }

    public static function rememberSiteRoot(): void
    {
        $root = rtrim(Uri::root(), '/') . '/';
        if ((string) ComponentHelper::getParams('com_supportplans')->get('notify_site_root', '') !== $root) {
            try {
                OfferHelper::saveParam('notify_site_root', $root);
            } catch (\Throwable $e) {
            }
        }
    }

    public static function unsubscribeUrl(object $client): string
    {
        return rtrim(self::siteRoot(), '/') . '/index.php?option=com_supportplans&task=unsubscribe.run&tmpl=component&c=' . (int) $client->id . '&t=' . self::unsubscribeToken($client);
    }

    /* ================================================================ rendering */

    private static function e($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }

    public static function brandName(): string
    {
        $params = ComponentHelper::getParams('com_supportplans');
        return trim((string) $params->get('brand_name', '')) ?: (string) Factory::getApplication()->get('sitename', '');
    }

    public static function clientVars(object $client): array
    {
        return [
            'client_name'  => trim((string) $client->name) ?: (trim((string) ($client->company ?? '')) ?: (string) $client->email),
            'client_company' => (string) ($client->company ?? ''),
            // The client's own salutation, else the general one ("Αγαπητέ/ή πελάτη").
            'greeting'     => trim((string) ($client->salutation ?? '')) ?: trim((string) self::setting('notify_greeting')),
            'client_email' => (string) $client->email,
            'company'      => self::brandName(),
        ];
    }

    public static function serviceVars(object $s): array
    {
        $days = self::daysUntil($s->expiry_date ?? null);
        $price = self::money($s->price ?? null);
        $duration = self::durationLabel(max(1, (int) ($s->duration_months ?? 12)));
        return [
            'service'       => (string) ($s->service_name ?? ''),
            'label'         => (string) ($s->label ?? ''),
            'expiry_date'   => self::dateGr($s->expiry_date ?? null),
            'days_left'     => $days === null ? '' : (string) $days,
            'expiry_phrase' => $days === null ? '' : self::expiryPhrase($days),
            'price'         => $price,
            'price_vat'     => $price !== '' ? self::money(self::withVat((float) $s->price)) : '',
            'vat_rate'      => self::vatLabel(),
            'duration'      => $duration,
            'price_line'    => $price !== '' ? self::t('Κόστος ανανέωσης') . ': ' . $price . ' + ' . self::t('Φ.Π.Α.') . ' ' . self::vatLabel() . ' (' . self::t('σύνολο') . ' ' . self::money(self::withVat((float) $s->price)) . ') / ' . $duration . '.' : '',
            'service_full'  => self::serviceFull($s),
        ];
    }

    public static function vatRate(): float
    {
        return max(0.0, min(100.0, (float) str_replace(',', '.', (string) self::setting('notify_vat_rate'))));
    }

    public static function vatLabel(): string
    {
        return rtrim(rtrim(number_format(self::vatRate(), 2, ',', ''), '0'), ',') . '%';
    }

    public static function withVat(float $net): float
    {
        return round($net * (1 + self::vatRate() / 100), 2);
    }

    public static function serviceFull(object $s): string
    {
        $name = trim((string) ($s->service_name ?? '')) ?: self::t('Υπηρεσία');
        $label = trim((string) ($s->label ?? ''));
        return $label !== '' ? $name . ' (' . $label . ')' : $name;
    }

    /**
     * Light markup (same as the offer texts) to HTML with {variables}. Placeholders in $blocks
     * are replaced afterwards by HTML the plugin builds itself (already escaped).
     */
    public static function renderText(string $text, array $vars, array $blocks = []): string
    {
        $html = OfferHelper::render($text, $vars);
        foreach ($blocks as $key => $block) {
            $ph = '{' . $key . '}';
            // A block (table, list, notice) must never end up inside a paragraph: when the text
            // continues on the next line ("{price_table}\nΓια την εξόφληση…"), the paragraph is split
            // around it. Browsers repair <p><table>, but Outlook for Windows gives every table
            // cell the paragraph's spacing, which made the rows tall.
            $html = preg_replace_callback('#<p([^>]*)>(.*?)</p>#s', static function ($m) use ($ph, $block) {
                if (strpos($m[2], $ph) === false) {
                    return $m[0];
                }
                $parts = explode($ph, $m[2]);
                $out = '';
                foreach ($parts as $i => $part) {
                    $part = preg_replace(['#^(\s*<br\s*/?>)+#i', '#(<br\s*/?>\s*)+$#i'], '', trim($part));
                    if (trim(strip_tags($part)) !== '') {
                        $out .= '<p' . $m[1] . '>' . $part . '</p>';
                    }
                    if ($i < count($parts) - 1) {
                        $out .= $block;
                    }
                }
                return $out;
            }, $html);
            $html = str_replace($ph, $block, $html);
        }
        // Empty paragraphs left by empty variables (e.g. no price).
        return preg_replace('#<p[^>]*>\s*</p>#', '', $html);
    }

    public static function subject(string $template, array $vars): string
    {
        $s = OfferHelper::vars($template, $vars);
        return trim(preg_replace('/[\r\n\t]+/', ' ', strip_tags($s)));
    }

    public static function servicesListHtml(int $clientId): string
    {
        if ($clientId < 1) {
            return '';
        }
        $rows = array_map([self::class, 'localized'], self::services(['client_id' => $clientId, 'status' => 'active']));
        if (!$rows) {
            return '';
        }
        $html = '<ul>';
        foreach ($rows as $s) {
            $html .= '<li><strong>' . self::e($s->service_name ?: self::t('Υπηρεσία')) . '</strong>' . ($s->label !== '' ? ' – ' . self::e($s->label) : '')
                . ($s->expiry_date ? ' (' . self::t('λήξη') . ' ' . self::e(self::dateGr($s->expiry_date)) . ')' : '') . '</li>';
        }
        return $html . '</ul>';
    }

    /** Maintenance updates, one per line: "Τύπος | Όνομα | Από | Σε". */
    public static function parseUpdates(string $text): array
    {
        $items = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
            $line = trim($line);
            if ($line === '') continue;
            $parts = array_map('trim', explode('|', $line));
            if (count($parts) === 1) $parts = ['', $parts[0]];
            $items[] = array_pad(array_slice($parts, 0, 4), 4, '');
        }
        return $items;
    }

    public static function updatesHtml(array $items): string
    {
        if (!$items) {
            return '';
        }
        $accent = self::accent();
        $th = 'style="text-align:left;padding:8px;border-bottom:2px solid ' . $accent . ';font-size:13px;"';
        $td = 'style="padding:8px;border-bottom:1px solid #e5e7eb;font-size:13px;vertical-align:top;"';
        $html = '<table class="sp-n-data" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:16px 0;">'
            . "<tr><th $th>" . self::t('Τύπος') . "</th><th $th>" . self::t('Στοιχείο') . "</th><th $th>" . self::t('Προηγούμενη έκδοση') . "</th><th $th>" . self::t('Νέα έκδοση') . '</th></tr>';
        foreach ($items as $i) {
            $html .= "<tr><td $td>" . self::e($i[0]) . "</td><td $td><strong>" . self::e($i[1]) . "</strong></td><td $td>" . self::e($i[2]) . "</td><td $td>" . self::e($i[3]) . '</td></tr>';
        }
        return $html . '</table>';
    }

    /**
     * Accent and text colours of the business (Settings), read directly from the parameters.
     * Not OfferHelper::brand(): that also builds the logo URL from the site address, which a
     * command-line cron run (Scheduled Tasks via cli/joomla.php) may not be able to resolve.
     */
    public static function brandColors(): array
    {
        $params = ComponentHelper::getParams('com_supportplans');
        $accent = trim((string) $params->get('accent_color', '#367d22'));
        $secondary = trim((string) $params->get('secondary_color', '#ffffff'));
        return [
            'accent' => preg_match('/^#[0-9a-fA-F]{6}$/', $accent) ? $accent : '#367d22',
            'secondary' => preg_match('/^#[0-9a-fA-F]{6}$/', $secondary) ? $secondary : '#ffffff',
        ];
    }

    private static function accent(): string
    {
        return self::brandColors()['accent'];
    }

    /**
     * Logo for the e-mails (absolute URL, PNG/JPG/GIF; '' = none). Mail clients do not show SVG:
     * the PNG made in "Ρυθμίσεις email" (notify_email_logo) wins, then the Dashboard logo if
     * it is already PNG/JPG/GIF.
     */
    public static function emailLogoUrl(): string
    {
        $params = ComponentHelper::getParams('com_supportplans');
        foreach ([(string) $params->get('notify_email_logo', ''), (string) $params->get('brand_logo', '')] as $path) {
            $path = trim($path);
            if ($path === '' || !preg_match('/\.(png|jpe?g|gif)(\?.*)?$/i', $path)) {
                continue;
            }
            if (preg_match('#^https?://#i', $path)) {
                return $path;
            }
            $file = JPATH_ROOT . '/' . ltrim(preg_replace('/\?.*$/', '', $path), '/');
            if (is_file($file)) {
                return self::siteRoot() . ltrim($path, '/') . (strpos($path, '?') === false ? '?v=' . filemtime($file) : '');
            }
        }
        return '';
    }

    /**
     * Fonts for the e-mails: Google Fonts with Greek. Web fonts show in Apple Mail, iOS, Outlook for
     * Mac and many Android apps; Gmail and Outlook for Windows use the fallback (Arial).
     */
    public const FONTS = [
        'geom'      => ['label' => 'Geom (όπως το Service Hub)', 'family' => 'Geom', 'css' => 'Geom:wght@400;600;700'],
        'inter'     => ['label' => 'Inter', 'family' => 'Inter', 'css' => 'Inter:wght@400;600;700'],
        'roboto'    => ['label' => 'Roboto', 'family' => 'Roboto', 'css' => 'Roboto:wght@400;500;700'],
        'open_sans' => ['label' => 'Open Sans', 'family' => 'Open Sans', 'css' => 'Open+Sans:wght@400;600;700'],
        'noto_sans' => ['label' => 'Noto Sans', 'family' => 'Noto Sans', 'css' => 'Noto+Sans:wght@400;600;700'],
        'arial'     => ['label' => 'Arial (χωρίς web font)', 'family' => '', 'css' => ''],
    ];

    /** Fonts for Outlook for Windows (installed fonts only; it cannot load web fonts). */
    public const OUTLOOK_FONTS = [
        'aptos'   => ['label' => 'Aptos (Microsoft 365 / νέο Outlook)', 'stack' => 'Aptos,Calibri,Arial,Helvetica,sans-serif'],
        'calibri' => ['label' => 'Calibri (όλα τα Office)', 'stack' => 'Calibri,Arial,Helvetica,sans-serif'],
        'arial'   => ['label' => 'Arial', 'stack' => 'Arial,Helvetica,sans-serif'],
    ];

    public static function outlookFontStack(): string
    {
        return (self::OUTLOOK_FONTS[(string) self::setting('notify_font_outlook')] ?? self::OUTLOOK_FONTS['aptos'])['stack'];
    }

    public static function font(): array
    {
        $key = (string) self::setting('notify_font');
        return self::FONTS[$key] ?? self::FONTS['geom'];
    }

    /** CSS font stack (no double quotes: it goes into style="…" attributes). */
    public static function fontStack(): string
    {
        $f = self::font();
        return ($f['family'] !== '' ? "'" . $f['family'] . "'," : '') . 'Arial,Helvetica,sans-serif';
    }

    /**
     * Logo for the e-mails with its display size: ['url' => …, 'w' => …, 'h' => 44] or []. Fixed
     * width/height keep the header in shape while a mail client still blocks the images.
     */
    public static function emailLogo(): array
    {
        $url = self::emailLogoUrl();
        if ($url === '') {
            return [];
        }
        $params = ComponentHelper::getParams('com_supportplans');
        $h = 44;
        $w = 0;
        foreach ([(string) $params->get('notify_email_logo', ''), (string) $params->get('brand_logo', '')] as $path) {
            $file = JPATH_ROOT . '/' . ltrim(preg_replace('/\?.*$/', '', trim($path)), '/');
            if ($path !== '' && !preg_match('#^https?://#i', $path) && is_file($file) && ($size = @getimagesize($file)) && $size[1] > 0) {
                $w = (int) round($size[0] * $h / $size[1]);
                break;
            }
        }
        if ($w > 220) {
            $h = (int) round($h * 220 / $w);
            $w = 220;
        }
        return ['url' => $url, 'w' => $w, 'h' => $h];
    }

    /**
     * Inline margins on the text blocks of the message. Outlook for Windows (Word engine) turns the
     * text of every table cell into a paragraph too, so a global p{margin} rule made table rows tall.
     */
    private static function inlineBlocks(string $html): string
    {
        $styles = [
            'p'  => 'margin:0 0 14px;',
            'h3' => 'margin:18px 0 8px;font-size:16px;',
            'h4' => 'margin:16px 0 6px;font-size:15px;',
            'ul' => 'margin:0 0 14px;padding-left:22px;',
            'ol' => 'margin:0 0 14px;padding-left:22px;',
            'li' => 'margin:0 0 4px;',
        ];
        return preg_replace_callback('#<(p|h3|h4|ul|ol|li)(\s[^>]*)?>#i', static function ($m) use ($styles) {
            $attrs = $m[2] ?? '';
            if (stripos($attrs, 'style=') !== false) {
                return $m[0];
            }
            return '<' . $m[1] . $attrs . ' style="' . $styles[strtolower($m[1])] . '">';
        }, $html);
    }

    /**
     * Outlook for Windows (Word engine) puts the text of every table cell in a paragraph of its own
     * with "auto" spacing before and after, which made the rows of the e-mail tables tall and the
     * text vertically centred. In the data tables (.sp-n-data) every cell's content is therefore
     * wrapped in an explicit paragraph with zero spacing (also the Word-only mso-margin-*-alt), and
     * the vertical alignment is repeated as an HTML attribute.
     */
    private static function outlookCells(string $html): string
    {
        return preg_replace_callback('#<table class="sp-n-data[^"]*".*?</table>#s', static function ($t) {
            return preg_replace_callback('#<(td|th)(\s[^>]*)?>(.*?)</\1>#s', static function ($m) {
                $attrs = $m[2] ?? '';
                $content = $m[3];
                $style = preg_match('/style="([^"]*)"/i', $attrs, $sm) ? $sm[1] : '';
                $keep = '';
                foreach (['font-size', 'font-weight', 'color', 'text-align', 'white-space', 'font-family'] as $prop) {
                    if (preg_match('/(?:^|;)\s*' . preg_quote($prop, '/') . '\s*:\s*([^;]+)/i', $style, $pm)) {
                        $keep .= $prop . ':' . trim($pm[1]) . ';';
                    }
                }
                $valign = preg_match('/vertical-align\s*:\s*(top|middle|bottom)/i', $style, $vm) ? strtolower($vm[1]) : 'top';
                if (stripos($attrs, 'valign=') === false) {
                    $attrs .= ' valign="' . $valign . '"';
                }
                if (trim($content) === '' || stripos($content, '<p') !== false) {
                    return '<' . $m[1] . $attrs . '>' . $content . '</' . $m[1] . '>';
                }
                return '<' . $m[1] . $attrs . '><p class="sp-n-cell" style="margin:0;mso-margin-top-alt:0;mso-margin-bottom-alt:0;line-height:18px;mso-line-height-rule:exactly;' . $keep . '">'
                    . $content . '</p></' . $m[1] . '>';
            }, $t[0]);
        }, $html);
    }

    /** Every table cell gets the font and an exact line height (Outlook does not inherit them). */
    private static function cellFonts(string $html): string
    {
        $font = 'font-family:' . self::fontStack() . ';';
        return preg_replace_callback('#<(td|th)(\s[^>]*)?>#i', static function ($m) use ($font) {
            $attrs = $m[2] ?? '';
            if (preg_match('/style="([^"]*)"/i', $attrs, $sm)) {
                if (stripos($sm[1], 'font-family') !== false) return $m[0];
                return '<' . $m[1] . str_replace($sm[0], 'style="' . $font . $sm[1] . '"', $attrs) . '>';
            }
            return '<' . $m[1] . $attrs . ' style="' . $font . '">';
        }, $html);
    }

    /** True when the Dashboard logo is an SVG (the e-mails need a PNG made from it). */
    public static function brandLogoIsSvg(): bool
    {
        return (bool) preg_match('/\.svg(\?.*)?$/i', trim((string) ComponentHelper::getParams('com_supportplans')->get('brand_logo', '')));
    }

    /** Branded e-mail layout: logo top right (or the business name when there is no usable logo). */
    public static function wrap(string $inner, string $unsubscribeUrl = '', string $card = ''): string
    {
        $params = ComponentHelper::getParams('com_supportplans');
        $accent = self::accent();
        $name = self::brandName();
        $logo = self::emailLogo();
        $font = self::font();
        $stack = self::fontStack();
        $head = $logo
            ? '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td>&nbsp;</td><td align="right" style="text-align:right;">'
                . '<img src="' . self::e($logo['url']) . '" alt="' . self::e($name) . '"' . ($logo['w'] ? ' width="' . $logo['w'] . '"' : '') . ' height="' . $logo['h'] . '"'
                . ' style="height:' . $logo['h'] . 'px;' . ($logo['w'] ? 'width:' . $logo['w'] . 'px;' : 'width:auto;') . 'max-width:220px;border:0;display:inline-block;font-size:16px;font-weight:bold;color:#111827;"></td></tr></table>'
            : '<span style="font-size:20px;font-weight:bold;color:#111827;">' . self::e($name) . '</span>';
        $footer = trim((string) self::setting('notify_footer'));
        if ($footer === '') {
            $footer = implode("\n", array_filter([$name, (string) $params->get('brand_address', ''), (string) $params->get('brand_phone', ''), (string) $params->get('brand_email', ''), (string) $params->get('brand_website', '')]));
        }
        $footerHtml = nl2br(self::e($footer));
        if ($unsubscribeUrl !== '') {
            $footerHtml .= '<br><br><a href="' . self::e($unsubscribeUrl) . '" style="color:#6b7280;">' . self::t('Διαγραφή από τις ενημερώσεις') . '</a>';
        }
        $webFont = $font['css'] !== ''
            // Not for Outlook for Windows: it cannot load web fonts and would fall back to Times.
            ? '<!--[if !mso]><!--><link href="https://fonts.googleapis.com/css2?family=' . $font['css'] . '&amp;display=swap" rel="stylesheet">'
                . '<style>@import url(https://fonts.googleapis.com/css2?family=' . $font['css'] . '&display=swap);</style><!--<![endif]-->'
            : '';
        $html = '<!DOCTYPE html><html lang="el" xmlns="http://www.w3.org/1999/xhtml" xmlns:o="urn:schemas-microsoft-com:office:office"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1"><meta name="x-apple-disable-message-reformatting">' . $webFont
            . '<style>body,td,th,p,li,a,span,strong{font-family:' . $stack . '}a{color:' . $accent . '}'
            // Phones: bank, IBAN and beneficiary one under the other.
            . '@media only screen and (max-width:520px){.sp-n-bank td{display:block!important;width:auto!important;border-top:0!important;padding:1px 12px!important}'
            . '.sp-n-bank td.sp-n-bank-name{border-top:1px solid #eef0f4!important;padding-top:9px!important}.sp-n-bank td.sp-n-bank-ben{padding-bottom:9px!important}}'
            // Very narrow phones: smaller margins so a whole IBAN still fits on one line.
            . '@media only screen and (max-width:380px){.sp-n-outer{padding:12px 4px!important}.sp-n-body{padding:20px 14px!important}.sp-n-bank td.sp-n-bank-iban,.sp-n-bank td.sp-n-bank-iban p{font-size:11.5px!important}}</style>'
            // Outlook for Windows: Arial, no extra spacing around tables and cell paragraphs.
            . '<!--[if mso]><style>body,table,td,th,p,li,a,span,strong{font-family:' . self::outlookFontStack() . '!important}table{border-collapse:collapse;mso-table-lspace:0pt;mso-table-rspace:0pt}.MsoNormal{margin:0}'
            . '.sp-n-cell{margin:0!important;mso-margin-top-alt:0!important;mso-margin-bottom-alt:0!important}</style>'
            . '<noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript><![endif]-->'
            . '</head><body style="margin:0;padding:0;background:#f3f4f6;font-family:' . $stack . ';">'
            . '<table class="sp-n-outer" role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;padding:24px 12px;"><tr><td align="center">'
            . '<!--[if mso]><table role="presentation" width="640" cellpadding="0" cellspacing="0"><tr><td><![endif]-->'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:640px;background:#ffffff;border-radius:10px;overflow:hidden;color:#1f2937;">'
            . '<tr><td style="padding:18px 22px;border-bottom:4px solid ' . $accent . ';">' . $head . '</td></tr>'
            . ($card !== '' ? '<tr><td style="padding:0;line-height:0;font-size:0;"><img src="' . self::e($card) . '" width="640" alt="" style="display:block;width:100%;max-width:640px;height:auto;border:0;"></td></tr>' : '')
            . '<tr><td class="sp-n-body" style="padding:24px 22px;font-size:15px;line-height:22px;mso-line-height-rule:exactly;">' . self::outlookCells(self::inlineBlocks($inner)) . '</td></tr>'
            . '<tr><td style="padding:16px 22px;background:#f9fafb;border-top:1px solid #e5e7eb;font-size:12px;color:#6b7280;line-height:18px;mso-line-height-rule:exactly;">' . $footerHtml . '</td></tr>'
            . '</table><!--[if mso]></td></tr></table><![endif]--></td></tr></table></body></html>';
        return self::cellFonts($html);
    }

    public static function toText(string $html): string
    {
        $html = preg_replace('#<(head|style)[^>]*>.*?</\1>#is', '', $html);
        $html = preg_replace('#<(br|/p|/tr|/li|/h[1-6])\s*/?>#i', "$0\n", $html);
        // Data tables (maintenance updates): cells separated by " | "; layout tables: line breaks.
        $html = preg_replace_callback('#<table class="sp-n-data[^"]*".*?</table>#is', static fn($m) => preg_replace(['#</?p\b[^>]*>\s*#i', '#</t[dh]>\s*(?=</tr>)#i', '#</t[dh]>#i'], ['', '', ' | '], $m[0]), $html);
        $html = preg_replace('#</t[dh]>#i', "\n", $html);
        $html = preg_replace('#<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', '$2 ($1)', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
        $text = preg_replace('/^[ \t]+|[ \t]+$/m', '', preg_replace('/[ \t]+/', ' ', $text));
        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /* ================================================================ building messages */

    /* ---------------------------------------------------------------- renewal reminders */

    /** before | today | after, from the days until expiry. */
    public static function state(?int $days): string
    {
        if ($days === null || $days > 0) return 'before';
        return $days === 0 ? 'today' : 'after';
    }

    /** "λήγει στις 12/11/2026" / "λήγει σήμερα, 12/11/2026" / "έληξε στις 12/11/2026" (light markup). */
    public static function phrase(object $s): string
    {
        $days = self::daysUntil($s->expiry_date ?? null);
        $template = (string) self::setting('notify_phrase_' . self::state($days));
        return OfferHelper::vars($template, ['date' => self::dateGr($s->expiry_date ?? null), 'days' => $days === null ? '' : (string) abs($days)]);
    }

    /**
     * [subject, html] of ONE reminder for one or more services of the same client. Every
     * service gets its own wording (before / today / after expiry); expired services add the
     * "after expiry" text (from the catalogue service, or the general one); prices are net,
     * with VAT and total underneath.
     */
    public static function buildRenewal($services, object $client): array
    {
        $prev = self::useLang($client);
        try {
            return self::buildRenewalIn($services, $client);
        } finally {
            self::useLang($prev);
        }
    }

    private static function buildRenewalIn($services, object $client): array
    {
        $services = array_map([self::class, 'localized'], array_values(is_array($services) ? $services : [$services]));
        usort($services, static fn($a, $b) => strcmp((string) $a->expiry_date, (string) $b->expiry_date) ?: ((int) $a->id <=> (int) $b->id));
        $first = $services[0];
        $states = array_map(static fn($x) => self::state(self::daysUntil($x->expiry_date)), $services);

        $plain = static fn(string $markup) => trim(preg_replace('/\*\*|__|(?<!\*)\*(?!\*)/', '', $markup));
        $vars = self::clientVars($client) + self::serviceVars($first) + [
            'services' => implode(', ', array_map([self::class, 'serviceFull'], $services)),
            'date'     => self::dateGr($first->expiry_date),
            'phrase'   => $plain(self::phrase($first)),
        ];
        // Old (v1.12.0) single-service wording stays available for custom texts.
        $vars['expiry_phrase'] = $vars['phrase'];

        if (count($services) === 1) {
            $status = OfferHelper::vars((string) self::setting('notify_intro_single'), ['service_full' => self::serviceFull($first), 'service' => (string) $first->service_name,
                'label' => (string) $first->label, 'phrase' => self::phrase($first), 'date' => self::dateGr($first->expiry_date)]);
        } else {
            $status = (string) self::setting('notify_intro_multi');
            foreach ($services as $x) {
                $status .= "\n- **" . self::serviceFull($x) . '**: ' . self::phrase($x);
            }
        }
        $blocks = [
            'services_status' => OfferHelper::render($status, []),
            'price_table'     => self::priceTable($services),
            'banks'           => self::banksTable(),
            'expired_notice'  => self::expiredNotice($services),
            // After the expiry: "if you have paid, contact us"; before / on the day, from the 2nd
            // reminder of the same expiry: "if it is already paid, ignore this message"; 1st: nothing.
            'paid_notice'     => in_array('after', $states, true)
                ? OfferHelper::render((string) self::setting('notify_paid_notice_after'), $vars)
                : (self::alreadyReminded($services)
                    ? OfferHelper::render((string) self::setting(count($services) > 1 ? 'notify_paid_notice_multi' : 'notify_paid_notice'), $vars) : ''),
        ];
        // Texts saved before v1.27.0 have no {paid_notice}: it goes after the banks (else at the end).
        $body = (string) self::setting('notify_renewal_body');
        if (strpos($body, '{paid_notice}') === false) {
            $body = strpos($body, '{banks}') !== false ? str_replace('{banks}', "{banks}\n\n{paid_notice}", $body) : rtrim($body) . "\n\n{paid_notice}";
        }
        $subjectKey = in_array('after', $states, true) ? 'notify_subject_after' : (in_array('today', $states, true) ? 'notify_subject_today' : 'notify_renewal_subject');
        return [
            self::subject((string) self::setting($subjectKey), $vars),
            self::wrap(self::renderText($body, $vars, $blocks)),
        ];
    }

    /**
     * True when a renewal reminder for the same services and expiry date has already gone out
     * (or is waiting to): the next ones say "if it is already paid, ignore this message".
     */
    public static function alreadyReminded(array $services): bool
    {
        $db = self::db();
        $or = [];
        foreach ($services as $x) {
            if (!$x->expiry_date) continue;
            $or[] = "CONCAT(',', m.service_ids, ',') LIKE " . $db->quote('%,' . (int) $x->id . ':' . $x->expiry_date . ',%');
        }
        if (!$or) return false;
        $q = $db->getQuery(true)->select('COUNT(*)')->from($db->quoteName(self::T_MESSAGES, 'm'))
            ->where("m.kind = 'renewal'")->where("m.status IN ('sent','sending','queued')")->where('(' . implode(' OR ', $or) . ')');
        return (int) $db->setQuery($q)->loadResult() > 0;
    }

    /** Compact card tables in the colours of the offer documents (readable on phones too). */
    private static function cardStyles(): array
    {
        $b = self::brandColors();
        $cell = 'padding:6px 10px;font-size:13px;line-height:18px;mso-line-height-rule:exactly;';
        return [
            'table' => 'style="width:100%;border-collapse:separate;border-spacing:0;margin:14px 0;border:1px solid #e4e7ec;border-radius:8px;overflow:hidden;"',
            'title' => 'style="background:' . $b['accent'] . ';color:' . $b['secondary'] . ';font-weight:700;text-align:left;' . $cell . 'padding-top:7px;padding-bottom:7px;"',
            'td'    => 'style="' . $cell . 'border-top:1px solid #eef0f4;text-align:left;vertical-align:top;"',
            'tdr'   => 'style="' . $cell . 'border-top:1px solid #eef0f4;text-align:right;vertical-align:top;white-space:nowrap;"',
            'sum'   => 'style="' . $cell . 'border-top:1px solid #eef0f4;text-align:left;color:#475467;"',
            'sumr'  => 'style="' . $cell . 'border-top:1px solid #eef0f4;text-align:right;white-space:nowrap;color:#475467;"',
            'total' => 'style="' . $cell . 'background:#fff3df;font-weight:800;text-align:left;"',
            'totalr'=> 'style="' . $cell . 'background:#fff3df;font-weight:800;text-align:right;white-space:nowrap;"',
            'small' => 'style="color:#667085;font-size:12px;"',
        ];
    }

    /**
     * "Οικονομική σύνοψη": one line per service with its net price (expiry and period in small
     * text underneath), then net total, VAT and total. Only services with a price.
     */
    public static function priceTable(array $services): string
    {
        $priced = array_values(array_filter($services, static fn($x) => $x->price !== null && $x->price !== ''));
        if (!$priced) {
            return '';
        }
        $c = self::cardStyles();
        $html = '<table class="sp-n-data" cellpadding="0" cellspacing="0" ' . $c['table'] . '>'
            . '<tr><td ' . $c['title'] . '>' . self::t('Οικονομική σύνοψη') . '</td><td ' . str_replace('text-align:left;', 'text-align:right;white-space:nowrap;', $c['title']) . '>' . self::t('Αξία προ ΦΠΑ') . '</td></tr>';
        $net = 0.0;
        foreach ($priced as $x) {
            $n = round((float) $x->price, 2);
            $net += $n;
            $html .= '<tr><td ' . $c['td'] . '><strong>' . self::e(self::serviceFull($x)) . '</strong><br><span ' . $c['small'] . '>' . self::t('λήξη') . ' ' . self::e(self::dateGr($x->expiry_date))
                . ' · ' . self::t('ανανέωση') . ' ' . self::e(self::durationLabel(max(1, (int) $x->duration_months))) . '</span></td><td ' . $c['tdr'] . '>' . self::e(self::money($n)) . '</td></tr>';
        }
        $vat = round($net * self::vatRate() / 100, 2);
        $html .= '<tr><td ' . $c['sum'] . '>' . self::t('Σύνολο προ ΦΠΑ') . '</td><td ' . $c['sumr'] . '>' . self::e(self::money($net)) . '</td></tr>'
            . '<tr><td ' . $c['sum'] . '>' . self::t('Φ.Π.Α.') . ' ' . self::e(self::vatLabel()) . '</td><td ' . $c['sumr'] . '>' . self::e(self::money($vat)) . '</td></tr>'
            . '<tr><td ' . $c['total'] . '>' . self::t('Σύνολο') . '</td><td ' . $c['totalr'] . '>' . self::e(self::money($net + $vat)) . '</td></tr>';
        return $html . '</table>';
    }

    /**
     * Bank accounts from the Settings. Wide screens: one line per bank (bank | IBAN | beneficiary);
     * phones (≤ 520px, via the .sp-n-bank rules in wrap()): bank, IBAN and beneficiary on separate
     * lines, so the IBAN fits on one line.
     */
    public static function banksTable(): string
    {
        $banks = OfferHelper::banks();
        if (!$banks) {
            return '';
        }
        $c = self::cardStyles();
        $cell = 'padding:7px 10px;font-size:13px;line-height:18px;mso-line-height-rule:exactly;border-top:1px solid #eef0f4;text-align:left;vertical-align:top;';
        $html = '<table class="sp-n-data sp-n-bank" cellpadding="0" cellspacing="0" ' . $c['table'] . '>'
            . '<tr><td colspan="3" ' . $c['title'] . '>' . self::t('Τραπεζικοί λογαριασμοί') . '</td></tr>';
        foreach ($banks as $b) {
            $html .= '<tr>'
                . '<td class="sp-n-bank-name" style="' . $cell . 'font-weight:700;">' . self::e(OfferHelper::upperGr((string) $b['name'])) . '</td>'
                . '<td class="sp-n-bank-iban" style="' . $cell . 'white-space:nowrap;font-family:Consolas,Menlo,monospace;">' . self::ibanHtml($b['iban']) . '</td>'
                . '<td class="sp-n-bank-ben" style="' . $cell . 'color:#475467;">' . self::e($b['beneficiary']) . '</td>'
                . '</tr>';
        }
        return $html . '</table>';
    }

    /** IBAN in groups of four characters, alternately bold, so that it is easy to read and copy. */
    public static function ibanHtml(string $iban): string
    {
        $compact = strtoupper(preg_replace('/\s+/', '', $iban));
        if ($compact === '') {
            return '';
        }
        $out = [];
        foreach (str_split($compact, 4) as $i => $group) {
            $out[] = $i % 2 === 0 ? '<strong>' . self::e($group) . '</strong>' : '<span style="color:#475467;">' . self::e($group) . '</span>';
        }
        return implode(' ', $out);
    }

    /**
     * Highlighted text for the services that have already expired (empty otherwise). Services
     * that share the same text get it once, naming them together ("A και B").
     */
    public static function expiredNotice(array $services): string
    {
        $byText = [];
        foreach ($services as $x) {
            if (self::state(self::daysUntil($x->expiry_date)) !== 'after') continue;
            // English messages: the English text of the catalogue (localized()), else the general English one.
            $text = trim((string) ($x->catalog_expired_text ?? '')) ?: (string) self::setting('notify_expired_text');
            $byText[$text][] = $x;
        }
        $html = '';
        foreach ($byText as $text => $list) {
            $names = array_map([self::class, 'serviceFull'], $list);
            $joined = count($names) > 1 ? implode(', ', array_slice($names, 0, -1)) . self::t(' και ') . end($names) : $names[0];
            $labels = array_values(array_unique(array_filter(array_map(static fn($x) => (string) $x->label, $list))));
            $html .= OfferHelper::render($text, ['service_full' => $joined, 'service' => implode(', ', array_map(static fn($x) => (string) $x->service_name, $list)),
                'label' => implode(', ', $labels), 'date' => self::dateGr($list[0]->expiry_date), 'company' => self::brandName()]);
        }
        return $html === '' ? '' : '<div style="border-left:4px solid #dc2626;background:#fef2f2;border-radius:6px;padding:10px 14px 0;margin:14px 0;font-size:14px;line-height:1.5;">' . $html . '</div>';
    }

    public static function buildReport(object $report, object $service, object $client): array
    {
        $prev = self::useLang($client);
        try {
            return self::buildReportIn($report, $service, $client);
        } finally {
            self::useLang($prev);
        }
    }

    private static function buildReportIn(object $report, object $service, object $client): array
    {
        $service = self::localized($service);
        $vars = self::clientVars($client) + self::serviceVars($service) + ['period' => (string) $report->period];
        $blocks = [
            'summary' => OfferHelper::render((string) $report->summary, $vars),
            'updates' => self::updatesHtml(self::parseUpdates((string) $report->items)),
        ];
        return [
            self::subject((string) self::setting('notify_report_subject'), $vars),
            self::wrap(self::renderText((string) self::setting('notify_report_body'), $vars, $blocks)),
        ];
    }

    /** [subject, html, unsubscribe url]; $client->id 0 = preview with the admin's details. */
    public static function buildCampaign(object $campaign, object $client): array
    {
        $prev = self::useLang($client);
        try {
            // English clients: the English version of the campaign when it has one.
            if (self::en() && trim((string) ($campaign->subject_en ?? '')) !== '' && trim((string) ($campaign->body_en ?? '')) !== '') {
                $campaign = clone $campaign;
                $campaign->subject = $campaign->subject_en;
                $campaign->body = $campaign->body_en;
            } elseif (self::en()) {
                self::useLang('el');
            }
            return self::buildCampaignIn($campaign, $client);
        } finally {
            self::useLang($prev);
        }
    }

    private static function buildCampaignIn(object $campaign, object $client): array
    {
        $vars = self::clientVars($client);
        $unsub = (int) $client->id > 0 ? self::unsubscribeUrl($client) : self::siteRoot() . '#';
        $photo = self::absUrl((string) ($campaign->card_image ?? ''));
        // {photo} places the photo inside the text; without it, it goes on top, full width.
        $inline = $photo !== '' && strpos((string) $campaign->body, '{photo}') !== false;
        $html = self::renderText((string) $campaign->body, $vars, ['services_list' => self::servicesListHtml((int) $client->id), 'banks' => self::banksTable(),
            'photo' => $inline ? self::photoBlock($photo) : '']);
        return [self::subject((string) $campaign->subject, $vars), self::wrap($html, $unsub, $inline ? '' : $photo), (int) $client->id > 0 ? $unsub : ''];
    }

    /** A photo inside the text of an email: full content width, rounded corners. */
    public static function photoBlock(string $url): string
    {
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:6px 0 18px;"><tr><td style="line-height:0;font-size:0;">'
            . '<img src="' . self::e($url) . '" width="596" alt="" style="display:block;width:100%;max-width:596px;height:auto;border:0;border-radius:12px;"></td></tr></table>';
    }

    /** Absolute URL of an image of the site ("images/x.jpg" -> "https://site/images/x.jpg"); '' stays ''. */
    public static function absUrl(string $path): string
    {
        $path = trim($path);
        if ($path === '' || preg_match('#^https?://#i', $path)) {
            return $path;
        }
        return self::siteRoot() . ltrim(preg_replace('/#.*$/', '', $path), '/');
    }

    /**
     * Queues a campaign for all its recipients (once: it is claimed atomically from draft or
     * scheduled). Returns the number of queued messages, or -1 when it was already queued.
     */
    public static function queueCampaign(int $id): int
    {
        $campaign = self::campaign($id);
        if (!$campaign) return -1;
        $ids = self::audience(json_decode((string) $campaign->audience, true) ?: ['mode' => 'all']);
        $db = self::db();
        $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_CAMPAIGNS))
            ->set(["status='queued'", 'queued=' . $db->quote(self::now()), 'recipients=' . count($ids)])
            ->where('id=' . $id)->where("status IN ('draft','scheduled')"))->execute();
        if ($db->getAffectedRows() < 1) return -1;
        $n = 0;
        foreach ($ids as $cid) {
            $client = self::client($cid);
            if (!$client) continue;
            [$subject, $body, $unsub] = self::buildCampaign($campaign, $client);
            $n += self::queue(['client_id' => $cid, 'campaign_id' => $id, 'kind' => 'campaign', 'ref' => 'campaign:' . $id . ':' . $cid,
                'to_email' => $client->email, 'subject' => $subject, 'body' => $body, 'unsub_url' => $unsub]) ? 1 : 0;
        }
        return $n;
    }

    /** Scheduled campaigns whose time has come (any time of the day). */
    public static function queueScheduledCampaigns(): int
    {
        $db = self::db();
        $ids = $db->setQuery($db->getQuery(true)->select('id')->from($db->quoteName(self::T_CAMPAIGNS))
            ->where("status='scheduled'")->where('send_at IS NOT NULL')->where('send_at<=' . $db->quote(self::now())))->loadColumn();
        $n = 0;
        foreach ($ids as $id) {
            $q = self::queueCampaign((int) $id);
            if ($q >= 0) {
                $n += $q;
                $c = self::campaign((int) $id);
                Activity::write('Αποστολές', 'Προγραμματισμένη αποστολή', 0, (string) ($c->subject ?? ''), [], 'ok', $q . ' μηνύματα σε ουρά', 'scheduler');
            }
        }
        return $n;
    }

    /* ================================================================ greetings */

    /** Orthodox Easter (Y-m-d) of a year: Julian computus + 13 days (1900-2099). */
    public static function easter(int $year): string
    {
        $a = $year % 4; $b = $year % 7; $c = $year % 19;
        $d = (19 * $c + 15) % 30; $e = (2 * $a + 4 * $b - $d + 34) % 7;
        $month = intdiv($d + $e + 114, 31); $day = (($d + $e + 114) % 31) + 1;
        return (new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day)))->modify('+13 days')->format('Y-m-d');
    }

    /** Name days that depend on Easter: key => [label, days from Easter, fixed MM-DD moved to Easter + days when it falls before it]. */
    public const MOVABLE_NAMEDAYS = [
        'lazaros'    => ['Λαζάρου (Λάζαρος, Λαζαρία) — Σάββατο του Λαζάρου', -8, ''],
        'vaios'      => ['Βαΐων (Βάιος, Βάγια) — Κυριακή των Βαΐων', -7, ''],
        'anastasios' => ['Ανάστασης (Αναστάσιος, Αναστασία) — Κυριακή του Πάσχα', 0, ''],
        'georgios'   => ['Αγίου Γεωργίου — 23 Απριλίου ή Δευτέρα του Πάσχα', 1, '04-23'],
        'markos'     => ['Αγίου Μάρκου — 25 Απριλίου ή Τρίτη του Πάσχα', 2, '04-25'],
        'zoi'        => ['Ζωοδόχου Πηγής (Ζωή, Πηγή) — Παρασκευή μετά το Πάσχα', 5, ''],
        'thomas'     => ['Αγίου Θωμά — Κυριακή μετά το Πάσχα', 7, ''],
        'triada'     => ['Αγίας Τριάδας (Τριαντάφυλλος) — Δευτέρα του Αγίου Πνεύματος', 50, ''],
    ];

    public const MONTHS_GEN = [1 => 'Ιανουαρίου', 'Φεβρουαρίου', 'Μαρτίου', 'Απριλίου', 'Μαΐου', 'Ιουνίου', 'Ιουλίου', 'Αυγούστου', 'Σεπτεμβρίου', 'Οκτωβρίου', 'Νοεμβρίου', 'Δεκεμβρίου'];

    /** Normalised name day: "MM-DD", a key of MOVABLE_NAMEDAYS or ''. */
    public static function namedayValue(int $day, int $month, string $movable): string
    {
        if (isset(self::MOVABLE_NAMEDAYS[$movable])) return $movable;
        return $day > 0 && $month > 0 && checkdate($month, $day, 2024) ? sprintf('%02d-%02d', $month, $day) : '';
    }

    /** Date (Y-m-d) of a name day in a year, or ''. 29 February is celebrated on the 28th in common years. */
    public static function namedayDate(string $nd, int $year): string
    {
        if (isset(self::MOVABLE_NAMEDAYS[$nd])) {
            [, $offset, $fixed] = self::MOVABLE_NAMEDAYS[$nd];
            $easter = self::easter($year);
            if ($fixed !== '') {
                $date = $year . '-' . $fixed;
                return $date < $easter ? self::addDays($easter, $offset) : $date;
            }
            return self::addDays($easter, $offset);
        }
        if (!preg_match('/^(\d{2})-(\d{2})$/', $nd, $m)) return '';
        [$mo, $d] = [(int) $m[1], (int) $m[2]];
        if ($mo === 2 && $d === 29 && !checkdate(2, 29, $year)) $d = 28;
        return checkdate($mo, $d, $year) ? sprintf('%04d-%02d-%02d', $year, $mo, $d) : '';
    }

    /** "23 Απριλίου" or the label of a movable name day. */
    public static function namedayLabel(string $nd): string
    {
        if (isset(self::MOVABLE_NAMEDAYS[$nd])) return self::MOVABLE_NAMEDAYS[$nd][0];
        return preg_match('/^(\d{2})-(\d{2})$/', $nd, $m) ? (int) $m[2] . ' ' . self::MONTHS_GEN[(int) $m[1]] : '';
    }

    /** Active clients with a name day in the next $days days (today included): [client, date], by date. */
    public static function upcomingNamedays(int $days = 30): array
    {
        $db = self::db();
        $rows = $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName(self::T_CLIENTS))
            ->where("status='active'")->where("nameday<>''"))->loadObjectList();
        $today = self::today();
        $until = self::addDays($today, $days);
        $year = (int) substr($today, 0, 4);
        $out = [];
        foreach ($rows as $c) {
            foreach ([$year, $year + 1] as $y) {
                $date = self::namedayDate((string) $c->nameday, $y);
                if ($date !== '' && $date >= $today && $date <= $until) {
                    $out[] = ['client' => $c, 'date' => $date];
                    break;
                }
            }
        }
        usort($out, static fn($a, $b) => [$a['date'], self::clientLabel($a['client'])] <=> [$b['date'], self::clientLabel($b['client'])]);
        return $out;
    }

    /** [subject, html, unsubscribe url] of the name day wishes; $client->id 0 = preview. */
    public static function buildNameday(object $client): array
    {
        $prev = self::useLang($client);
        try {
            return self::buildNamedayIn($client);
        } finally {
            self::useLang($prev);
        }
    }

    private static function buildNamedayIn(object $client): array
    {
        $vars = self::clientVars($client);
        $unsub = (int) $client->id > 0 ? self::unsubscribeUrl($client) : self::siteRoot() . '#';
        $html = self::renderText((string) self::setting('notify_nameday_body'), $vars, ['banner' => self::namedayBanner(), 'banks' => self::banksTable()]);
        return [self::subject((string) self::setting('notify_nameday_subject'), $vars), self::wrap($html, $unsub, self::absUrl((string) self::setting('notify_nameday_image'))), (int) $client->id > 0 ? $unsub : ''];
    }

    /** Colourful "Χρόνια Πολλά!" banner of the name day wishes ({banner}); Outlook shows the plain colour. */
    /** [background css, Outlook colour, text colour] of the {banner}. */
    public static function bannerColors(): array
    {
        $hex = static function (string $key): string {
            $v = strtolower(trim((string) self::setting($key)));
            return preg_match('/^#[0-9a-f]{6}$/', $v) ? $v : (string) self::defaults()[$key];
        };
        $bg1 = $hex('notify_banner_bg1');
        $text = $hex('notify_banner_text');
        if (!(int) self::setting('notify_banner_gradient')) {
            return ['background-color:' . $bg1 . ';', $bg1, $text];
        }
        $stops = [$bg1, $hex('notify_banner_bg2')];
        $bg3 = strtolower(trim((string) self::setting('notify_banner_bg3')));
        if (preg_match('/^#[0-9a-f]{6}$/', $bg3)) $stops[] = $bg3;
        $css = count($stops) === 3 ? $stops[0] . ' 0%,' . $stops[1] . ' 55%,' . $stops[2] . ' 100%' : $stops[0] . ' 0%,' . $stops[1] . ' 100%';
        // Outlook for Windows: no gradients, the middle colour.
        return ['background-color:' . $stops[1] . ';background-image:linear-gradient(135deg,' . $css . ');', $stops[1], $text];
    }

    public static function namedayBanner(): string
    {
        $font = self::fontStack();
        [$bgCss, $bgMso, $fg] = self::bannerColors();
        $pill = static function (string $text, string $bg, string $fg) use ($font): string {
            return '<td style="padding:4px;"><span style="display:inline-block;padding:6px 13px;border-radius:999px;background:' . $bg . ';color:' . $fg . ';font-family:' . $font . ';font-size:13px;line-height:18px;font-weight:bold;white-space:nowrap;">' . $text . '</span></td>';
        };
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 22px;border-collapse:separate;">'
            . '<tr><td align="center" bgcolor="' . $bgMso . '" style="' . $bgCss . 'border-radius:16px;padding:26px 18px 24px;text-align:center;">'
            . '<div style="font-size:30px;line-height:40px;letter-spacing:4px;">🎈🎉🎂🎁🎊</div>'
            . '<div style="font-family:' . $font . ';font-size:34px;line-height:42px;font-weight:bold;color:' . $fg . ';padding-top:6px;text-shadow:0 2px 6px rgba(0,0,0,.14);">' . self::t('Χρόνια Πολλά!') . '</div>'
            . '<div style="font-family:' . $font . ';font-size:16px;line-height:24px;color:' . $fg . ';padding-top:6px;">' . self::t('Χαρούμενη γιορτή, γεμάτη χαμόγελα! 🌟') . '</div>'
            . '</td></tr><tr><td align="center" style="padding-top:12px;"><table role="presentation" cellpadding="0" cellspacing="0" align="center"><tr>'
            . $pill(self::t('🌸 Υγεία'), '#ffe4ef', '#be185d') . $pill(self::t('💛 Χαρά'), '#fff4cc', '#a16207') . $pill(self::t('❤️ Αγάπη'), '#fee2e2', '#b91c1c') . $pill(self::t('⭐ Επιτυχία'), '#e0f2fe', '#1d4ed8')
            . '</tr></table></td></tr></table>';
    }

    /** The wishes of the clients who celebrate today (once a year each; not to unsubscribed clients). */
    public static function queueNamedays(): int
    {
        if (!(int) self::setting('notify_nameday_enabled')) return 0;
        $today = self::today();
        $n = 0;
        foreach (self::upcomingNamedays(0) as $row) {
            $c = $row['client'];
            if ($row['date'] !== $today || $c->unsubscribed_at) continue;
            [$subject, $body, $unsub] = self::buildNameday($c);
            $n += self::queue(['client_id' => (int) $c->id, 'kind' => 'greeting', 'ref' => 'nameday:' . (int) $c->id . ':' . substr($today, 0, 4),
                'to_email' => $c->email, 'subject' => $subject, 'body' => $body, 'unsub_url' => $unsub]) ? 1 : 0;
        }
        return $n;
    }

    /**
     * Ready-made greeting campaigns: key => [label, subject, body, send date (Y-m-d) of the next occasion].
     */
    public static function campaignPresets(): array
    {
        $today = self::today();
        $y = (int) substr($today, 0, 4);
        $next = static fn(string $md) => $y . '-' . $md >= $today ? $y . '-' . $md : ($y + 1) . '-' . $md;
        $xmas = $next('12-22');
        $newYearSend = $next('12-30');
        $newYear = (int) substr($newYearSend, 0, 4) + 1;
        $easterSend = self::addDays(self::easter($y), -3);
        if ($easterSend < $today) $easterSend = self::addDays(self::easter($y + 1), -3);
        $thanks = "\n\nΣας ευχαριστούμε για την εμπιστοσύνη και τη συνεργασία μας.";
        $sign = "\n\nΜε εκτίμηση,\n{company}";
        $thanksEn = "\n\nThank you for your trust and our cooperation.";
        $signEn = "\n\nKind regards,\n{company}";
        $xy = (int) substr($xmas, 0, 4) + 1;
        // English versions (subject, text) for the clients with "Επικοινωνία στα αγγλικά".
        $en = [
            'christmas_newyear' => ['Merry Christmas & a Happy ' . $xy . '! 🎄', "{greeting},\n\nWe wish you a **Merry Christmas** and a happy and creative **" . $xy . "**, full of health, joy and success! 🎄✨" . $thanksEn . $signEn],
            'christmas' => ['Merry Christmas! 🎄', "{greeting},\n\nWe wish you a **Merry Christmas**, full of love, warmth and beautiful moments with your loved ones! 🎄🎁" . $thanksEn . $signEn],
            'newyear' => ['Happy ' . $newYear . '! 🥂', "{greeting},\n\nMay **" . $newYear . "** be a year full of health, optimism and success! 🥂🎆" . $thanksEn . $signEn],
            'easter' => ['Happy Easter! 🕯️', "{greeting},\n\nWe wish you a **Happy Easter**, with health, love and joy for you and your loved ones! 🕯️🌷" . $thanksEn . $signEn],
            'holidays' => ['Notice: {company} summer holidays ☀️', "{greeting},\n\nPlease note that due to the summer holidays our office will be closed from **[from date]** to **[to date]** inclusive.\n\nYour services (hosting, email, domains) operate as usual and are monitored for any emergencies. All other requests will be handled in order of priority as soon as we return.\n\nHave a wonderful summer! ☀️🌊" . $signEn],
            'card' => ['Warm wishes from our team', "{greeting},\n\nWe wish you health, joy and every success!" . $thanksEn . $signEn],
        ];
        return self::campaignPresetsGr($xmas, $newYear, $newYearSend, $easterSend, $next, $thanks, $sign, $en);
    }

    private static function campaignPresetsGr(string $xmas, int $newYear, string $newYearSend, string $easterSend, callable $next, string $thanks, string $sign, array $en): array
    {
        $out = [
            'christmas_newyear' => ['🎄 Χριστούγεννα & Πρωτοχρονιά', 'Καλά Χριστούγεννα & ευτυχισμένο ' . ((int) substr($xmas, 0, 4) + 1) . '! 🎄',
                "{greeting},\n\nσας ευχόμαστε ολόψυχα **Καλά Χριστούγεννα** και ένα ευτυχισμένο και δημιουργικό **" . ((int) substr($xmas, 0, 4) + 1) . "**, με υγεία, χαρά και κάθε επιτυχία! 🎄✨" . $thanks . $sign, $xmas],
            'christmas' => ['🎅 Χριστούγεννα', 'Καλά Χριστούγεννα! 🎄',
                "{greeting},\n\nσας ευχόμαστε **Καλά Χριστούγεννα**, γεμάτα αγάπη, ζεστασιά και όμορφες στιγμές με τους ανθρώπους σας! 🎄🎁" . $thanks . $sign, $xmas],
            'newyear' => ['🥂 Πρωτοχρονιά', 'Ευτυχισμένο ' . $newYear . '! 🥂',
                "{greeting},\n\nσας ευχόμαστε το **" . $newYear . "** να είναι μια χρονιά γεμάτη υγεία, αισιοδοξία και επιτυχίες! 🥂🎆" . $thanks . $sign, $newYearSend],
            'easter' => ['🐣 Πάσχα', 'Καλό Πάσχα & Καλή Ανάσταση! 🕯️',
                "{greeting},\n\nσας ευχόμαστε **Καλό Πάσχα** και **Καλή Ανάσταση**, με υγεία, αγάπη και χαρά για εσάς και τους δικούς σας! 🕯️🌷" . $thanks . $sign, $easterSend],
            'holidays' => ['🏖️ Ενημέρωση για διακοπές', 'Ενημέρωση: θερινές διακοπές {company} ☀️',
                "{greeting},\n\nσας ενημερώνουμε ότι λόγω θερινών διακοπών το γραφείο μας θα παραμείνει κλειστό από **[από ημερομηνία]** έως και **[έως ημερομηνία]**.\n\nΟι υπηρεσίες σας (hosting, email, domains) λειτουργούν κανονικά και παρακολουθούνται για τυχόν επείγοντα. Τα υπόλοιπα αιτήματά σας θα εξυπηρετηθούν με σειρά προτεραιότητας μόλις επιστρέψουμε.\n\nΣας ευχόμαστε καλό καλοκαίρι! ☀️🌊" . $sign, $next('07-31')],
            'card' => ['💌 Ελεύθερη κάρτα', 'Θερμές ευχές από την ομάδα μας',
                "{greeting},\n\nσας ευχόμαστε υγεία, χαρά και κάθε επιτυχία!" . $thanks . $sign, ''],
        ];
        foreach ($out as $k => $p) {
            $out[$k][4] = $en[$k][0] ?? '';
            $out[$k][5] = $en[$k][1] ?? '';
        }
        return $out;
    }

    /** Text left from a preset that must be completed before sending ("[από ημερομηνία]"). */
    public static function unfilled(string $text): string
    {
        return preg_match('/\[(από|έως) ημερομηνία\]|\[(from|to) date\]/u', $text, $m) ? $m[0] : '';
    }


    /** Queues a message; a duplicate non-empty ref is ignored. Returns the id or 0. */
    public static function queue(array $m): int
    {
        $db = self::db();
        $now = self::now();
        $cols = [
            'client_id' => (int) ($m['client_id'] ?? 0),
            'kind'      => $db->quote($m['kind']),
            'to_email'  => $db->quote($m['to_email']),
            'subject'   => $db->quote(mb_substr((string) $m['subject'], 0, 255)),
            'body'      => $db->quote($m['body']),
            'unsub_url' => $db->quote((string) ($m['unsub_url'] ?? '')),
            'status'    => $db->quote('queued'),
            'created'   => $db->quote($now),
            'scheduled' => $db->quote($m['scheduled'] ?? $now),
        ];
        // NULL keeps the unique ref index free for messages without a ref.
        $cols['ref'] = empty($m['ref']) ? 'NULL' : $db->quote($m['ref']);
        $cols['service_id'] = empty($m['service_id']) ? 'NULL' : (int) $m['service_id'];
        $cols['campaign_id'] = empty($m['campaign_id']) ? 'NULL' : (int) $m['campaign_id'];
        if (self::$manual) $cols['manual'] = 1;
        $cols['service_ids'] = $db->quote((string) ($m['service_ids'] ?? ''));
        $sql = 'INSERT IGNORE INTO ' . $db->quoteName(self::T_MESSAGES) . ' (' . implode(',', array_map([$db, 'quoteName'], array_keys($cols))) . ') VALUES (' . implode(',', $cols) . ')';
        $db->setQuery($sql)->execute();
        return (int) $db->getAffectedRows() > 0 ? (int) $db->insertid() : 0;
    }

    /** "12:2027-02-25,15:2027-02-24": the services of a reminder with the expiry it was written for. */
    private static function serviceIdsField(array $services): string
    {
        return implode(',', array_map(static fn($x) => (int) $x->id . ':' . $x->expiry_date, $services));
    }

    /** Manual reminder ("Υπενθύμιση τώρα"): the service together with its group. Returns the message id. */
    public static function queueRenewal(object $service): int
    {
        $client = self::client((int) $service->client_id);
        if (!$client) {
            return 0;
        }
        $group = [$service];
        foreach (self::groups(self::candidates((int) $client->id, false)) as $g) {
            if (in_array((int) $service->id, array_map(static fn($x) => (int) $x->id, $g), true)) {
                $group = $g;
                break;
            }
        }
        return self::queueRenewalFor($group, $client);
    }

    /** Manual reminder for the services chosen by the user (any services of the same client). */
    public static function queueRenewalFor(array $services, object $client): int
    {
        $services = array_values(array_filter($services, static fn($x) => (int) $x->client_id === (int) $client->id && $x->expiry_date));
        if (!$services) {
            return 0;
        }
        usort($services, static fn($a, $b) => strcmp((string) $a->expiry_date, (string) $b->expiry_date));
        [$subject, $body] = self::buildRenewal($services, $client);
        return self::queue(['client_id' => $client->id, 'service_id' => $services[0]->id, 'service_ids' => self::serviceIdsField($services), 'kind' => 'renewal',
            'to_email' => $client->email, 'subject' => $subject, 'body' => $body]);
    }

    /** Active services of a client that have an expiry date (the ones a reminder can be about). */
    public static function remindable(int $clientId): array
    {
        return array_values(array_filter(self::services(['client_id' => $clientId, 'status' => 'active']), static fn($x) => (bool) $x->expiry_date));
    }

    /**
     * Active client services with an expiry that can still get reminders: not past their own
     * last reminder day. Grouped per client. $auto = only services with automatic reminders.
     */
    public static function candidates(?int $clientId = null, bool $auto = true): array
    {
        $db = self::db();
        $today = self::today();
        $q = self::servicesQuery()->where("s.status='active'")->where("c.status='active'")->where('s.expiry_date IS NOT NULL')
            ->where('s.expiry_date BETWEEN ' . $db->quote(self::addDays($today, -90)) . ' AND ' . $db->quote(self::addDays($today, 400)))
            ->order('s.client_id ASC, s.expiry_date ASC, s.id ASC');
        if ($auto) $q->where('s.auto_remind=1');
        if ($clientId) $q->where('s.client_id=' . $clientId);
        $out = [];
        foreach ($db->setQuery($q)->loadObjectList() as $x) {
            $days = self::daysUntil($x->expiry_date);
            $offsets = self::reminderDays($x);
            if ($days === null || ($auto && (!$offsets || $days < min($offsets)))) continue;
            $out[] = $x;
        }
        return $out;
    }

    /**
     * Groups the services of each client whose expiry dates are close: sorted by date, a service
     * joins the group while it expires at most notify_group_days after the previous one.
     */
    public static function groups(array $services): array
    {
        $window = max(0, (int) self::setting('notify_group_days'));
        $groups = [];
        $current = [];
        $last = null;
        foreach ($services as $x) {
            if ($current && ((int) $current[0]->client_id !== (int) $x->client_id || $last === null
                || (int) self::date($last)->diff(self::date($x->expiry_date))->days > $window)) {
                $groups[] = $current;
                $current = [];
            }
            $current[] = $x;
            $last = $x->expiry_date;
        }
        if ($current) $groups[] = $current;
        return $groups;
    }

    /**
     * The reminder day of a group that has been reached today, counted from the earliest expiry
     * of the group, with the reminder days of all its services. null = nothing due yet.
     */
    public static function groupOffset(array $group): ?int
    {
        $offsets = [];
        foreach ($group as $x) $offsets = array_merge($offsets, self::reminderDays($x));
        $days = self::daysUntil($group[0]->expiry_date);
        $reached = array_filter(array_unique($offsets), static fn($o) => $o >= $days);
        return $reached ? min($reached) : null;
    }

    /** Next date on which a reminder will go out for a group (for the overview); null = none. */
    public static function nextReminderDate(array $group): ?string
    {
        $offsets = [];
        foreach ($group as $x) $offsets = array_merge($offsets, self::reminderDays($x));
        $offsets = array_unique($offsets);
        rsort($offsets);
        $current = self::groupOffset($group);
        if ($current !== null && !self::groupCovered($group, $current)) {
            return self::today();
        }
        foreach ($offsets as $o) {
            $date = self::addDays($group[0]->expiry_date, -$o);
            if ($date > self::today()) return $date;
        }
        return null;
    }

    /** Per client service with automatic reminders: next reminder date and size of its group. */
    public static function schedule(?int $clientId = null): array
    {
        $out = [];
        foreach (self::groups(self::candidates($clientId)) as $group) {
            $next = self::nextReminderDate($group);
            foreach ($group as $x) {
                $out[(int) $x->id] = ['date' => $next, 'size' => count($group)];
            }
        }
        return $out;
    }

    private static function groupCovered(array $group, int $offset): bool
    {
        $db = self::db();
        foreach ($group as $x) {
            $n = (int) $db->setQuery($db->getQuery(true)->select('COUNT(*)')->from($db->quoteName(self::T_SENT))
                ->where('service_id=' . (int) $x->id)->where('expiry_date=' . $db->quote($x->expiry_date))->where('offset_days=' . $offset))->loadResult();
            if (!$n) return false;
        }
        return true;
    }

    /* ================================================================ sending */    /* ================================================================ sending */

    /** Atomically claims and sends one queued message. */
    public static function sendNow(int $id): bool
    {
        $db = self::db();
        $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_MESSAGES))
            ->set(["status='sending'", 'attempts=attempts+1', 'claimed=' . $db->quote(self::now())])
            ->where('id=' . $id)->where("status='queued'"))->execute();
        if ($db->getAffectedRows() < 1) {
            return false;
        }
        return self::deliver(self::message($id));
    }

    private static function deliver(object $m): bool
    {
        $db = self::db();
        $set = static function (array $fields) use ($db, $m) {
            $sets = [];
            foreach ($fields as $k => $v) {
                $sets[] = $db->quoteName($k) . '=' . ($v === null ? 'NULL' : (is_int($v) ? $v : $db->quote($v)));
            }
            $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_MESSAGES))->set($sets)->where('id=' . (int) $m->id))->execute();
        };

        $client = (int) $m->client_id > 0 ? self::client((int) $m->client_id) : null;
        $skip = self::skipReason($m, $client);
        if ($skip !== '') {
            if ($m->kind === 'renewal') {
                self::cancelRenewal((int) $m->id, $skip);
            } else {
                $set(['status' => 'cancelled', 'last_error' => $skip]);
            }
            return false;
        }

        $error = '';
        try {
            // Tests go to the administrator only; everything sent to clients is copied to the archive.
            $mailer = self::senderMailer(self::senderTypeOf($m), $m->kind !== 'test');
            $bcc = trim((string) self::setting('notify_bcc'));
            if ($m->kind === 'renewal' && $bcc !== '' && filter_var($bcc, FILTER_VALIDATE_EMAIL)) {
                $mailer->addBcc($bcc);
            }
            if (in_array($m->kind, ['campaign', 'greeting'], true) && (string) $m->unsub_url !== '') {
                $mailer->addCustomHeader('List-Unsubscribe', '<' . $m->unsub_url . '>');
                $mailer->addCustomHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            }
            $mailer->addRecipient((string) $m->to_email);
            $mailer->setSubject(preg_replace('/[\r\n]+/', ' ', (string) $m->subject));
            $mailer->isHtml(true);
            $mailer->setBody((string) $m->body);
            $mailer->AltBody = self::toText((string) $m->body);
            $ok = $mailer->Send();
            if ($ok !== true) {
                $error = (string) ($mailer->ErrorInfo ?? '') ?: 'Η αποστολή απέτυχε.';
            }
        } catch (\Throwable $e) {
            $error = $e->getMessage() ?: get_class($e);
        }

        if ($error === '') {
            $set(['status' => 'sent', 'sent' => self::now(), 'last_error' => null]);
            return true;
        }
        $retry = (int) $m->attempts < self::MAX_ATTEMPTS && $m->kind !== 'test';
        $set(['status' => $retry ? 'queued' : 'failed', 'last_error' => mb_substr($error, 0, 1000), 'scheduled' => self::now(900 * max(1, (int) $m->attempts))]);
        return false;
    }

    /** [name, email] that a document type is sent from (for display). */
    public static function senderOf(string $docType = ''): array
    {
        $pick = static function (string $key) use ($docType): string {
            $own = $docType !== '' ? trim((string) self::setting('doc_' . $docType . '_' . $key)) : '';
            return $own !== '' ? $own : trim((string) self::setting('notify_' . $key));
        };
        // Same rules as senderMailer(): own email (+ name or company), else Joomla's sender.
        $app = Factory::getApplication();
        $email = $pick('from_email');
        $name = trim(preg_replace('/[\r\n"<>]+/', '', $pick('from_name')));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [$name !== '' ? $name : self::brandName(), $email];
        }
        return [$name !== '' ? $name : (string) $app->get('fromname'), (string) $app->get('mailfrom')];
    }

    /**
     * Mailer with the sender, name and reply-to of the email settings. With a document type
     * (offer / structure / plan), that type's own sender is used where set (Αποστολείς εγγράφων).
     */
    public static function senderMailer(string $docType = '', bool $archive = true)
    {
        $mailer = self::mailer();
        if ($archive) {
            self::archiveCopy($mailer);
        }
        $pick = static function (string $key) use ($docType): string {
            $own = $docType !== '' ? trim((string) self::setting('doc_' . $docType . '_' . $key)) : '';
            return $own !== '' ? $own : trim((string) self::setting('notify_' . $key));
        };
        $fromEmail = $pick('from_email');
        $fromName = trim(preg_replace('/[\r\n"<>]+/', '', $pick('from_name')));
        if ($fromEmail !== '' && filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            $mailer->setSender([$fromEmail, $fromName !== '' ? $fromName : self::brandName()]);
        } elseif ($fromName !== '') {
            $mailer->setSender([(string) Factory::getApplication()->get('mailfrom'), $fromName]);
        }
        $replyTo = $pick('reply_to');
        if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $mailer->addReplyTo($replyTo);
        }
        return $mailer;
    }

    /** Central archive: hidden copy of the message (Ρυθμίσεις email → Κεντρικό αρχείο). */
    public static function archiveCopy($mailer): void
    {
        $a = trim((string) self::setting('notify_archive_email'));
        if ($a !== '' && filter_var($a, FILTER_VALIDATE_EMAIL)) {
            try {
                $mailer->addBcc($a);
            } catch (\Throwable $e) {
            }
        }
    }

    private static function mailer()
    {
        $container = Factory::getContainer();
        if (interface_exists(MailerFactoryInterface::class) && $container->has(MailerFactoryInterface::class)) {
            return $container->get(MailerFactoryInterface::class)->createMailer();
        }
        return Factory::getMailer();
    }

    /** Sender of a message: payment reminders, greetings & campaigns have their own (tests too). */
    public static function senderTypeOf(object $m): string
    {
        if ($m->kind === 'invoice') return 'invoice';
        if (in_array($m->kind, ['greeting', 'campaign'], true)) return 'greeting';
        if ($m->kind === 'siteupdate') return 'maintenance';
        if ($m->kind === 'test' && preg_match('/^test-(greeting|invoice|maintenance):/', (string) ($m->ref ?? ''), $mm)) return $mm[1];
        return '';
    }

    /** Last checks before sending: a queued message may no longer be appropriate. */
    private static function skipReason(object $m, ?object $client): string
    {
        if ($m->kind === 'test') return '';
        // "Αποστολή ξανά": the address was chosen by hand, now.
        if (strpos((string) ($m->ref ?? ''), 'resend:') === 0) return '';
        if ($m->kind === 'invoice') {
            // Only while the invoice is still unpaid and its email has not changed.
            $inv = preg_match('/^invoice:(\d+):/', (string) $m->ref, $mm) ? self::invoice((int) $mm[1]) : null;
            if (!$inv) return 'Το παραστατικό διαγράφηκε.';
            if ($inv->status !== 'open') return 'Το παραστατικό εξοφλήθηκε.';
            if (strcasecmp((string) $inv->email, (string) $m->to_email) !== 0) return 'Το email του παραστατικού άλλαξε.';
            if ($client && $client->status !== 'active') return 'Ο πελάτης είναι ανενεργός.';
            return '';
        }
        if (!$client) return 'Ο πελάτης δεν υπάρχει πλέον.';
        if ($client->status !== 'active') return 'Ο πελάτης είναι ανενεργός.';
        if (in_array($m->kind, ['campaign', 'greeting'], true) && $client->unsubscribed_at) return 'Ο πελάτης έχει διαγραφεί από τις ενημερώσεις.';
        if (strcasecmp((string) $client->email, (string) $m->to_email) !== 0) return 'Το email του πελάτη άλλαξε μετά τη δημιουργία του μηνύματος.';
        if ($m->kind === 'renewal') {
            // Every service of the reminder must still be active with the expiry it was written for.
            $items = [];
            foreach (array_filter(explode(',', (string) ($m->service_ids ?? ''))) as $pair) {
                [$sid, $exp] = array_pad(explode(':', $pair, 2), 2, '');
                $items[(int) $sid] = $exp;
            }
            if (!$items && $m->ref && preg_match('/^renewal:(\d+):(\d{4}-\d{2}-\d{2}):/', (string) $m->ref, $mm)) {
                $items[(int) $mm[1]] = $mm[2]; // v1.12.0 reminders
            }
            foreach ($items as $sid => $exp) {
                $s = self::service($sid);
                if (!$s || $s->status !== 'active') return 'Μία από τις υπηρεσίες δεν είναι πλέον ενεργή.';
                if ($exp !== '' && $exp !== (string) $s->expiry_date) return 'Η ημερομηνία λήξης άλλαξε (η υπηρεσία ανανεώθηκε).';
            }
        }
        return '';
    }

    /** Sends the next batch of due messages. Returns [sent, failed]. */
    public static function processQueue(?int $limit = null): array
    {
        $db = self::db();
        // Messages left in "sending" by an interrupted run go back to the queue.
        $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_MESSAGES))->set("status='queued'")
            ->where("status='sending'")->where('claimed<' . $db->quote(self::now(-1800))))->execute();
        $limit = $limit ?: max(1, min(200, (int) self::setting('notify_batch_size')));
        $ids = $db->setQuery($db->getQuery(true)->select('id')->from($db->quoteName(self::T_MESSAGES))
            ->where("status='queued'")->where('scheduled<=' . $db->quote(self::now()))->order('scheduled ASC, id ASC'), 0, $limit)->loadColumn();
        $sent = $failed = 0;
        foreach ($ids as $id) {
            $m = self::message((int) $id);
            if (!$m || $m->status !== 'queued') continue;
            self::sendNow((int) $id) ? $sent++ : $failed++;
        }
        return [$sent, $failed];
    }

    /**
     * Queues the renewal reminders that are due. Services of the same client with close expiry
     * dates go out together in one message. For each group the reminder day reached today is
     * counted from its earliest expiry; every service is marked for (expiry, day) in T_SENT, so
     * a reminder is sent once, a missed day catches up with one message, and a service that
     * leaves the group (e.g. renewed) is not reminded again for a day already covered.
     */
    public static function queueRenewals(): int
    {
        $db = self::db();
        $queued = 0;
        foreach (self::groups(self::candidates()) as $group) {
            $offset = self::groupOffset($group);
            if ($offset === null) continue;
            // Claim the markers first: a parallel run that loses the race inserts nothing and skips.
            $claimed = 0;
            foreach ($group as $x) {
                $db->setQuery('INSERT IGNORE INTO ' . $db->quoteName(self::T_SENT) . ' (service_id, expiry_date, offset_days, message_id, created) VALUES ('
                    . (int) $x->id . ',' . $db->quote($x->expiry_date) . ',' . $offset . ',0,' . $db->quote(self::now()) . ')')->execute();
                $claimed += (int) $db->getAffectedRows();
            }
            if (!$claimed) continue;
            $client = self::client((int) $group[0]->client_id);
            [$subject, $body] = self::buildRenewal($group, $client);
            $id = self::queue(['client_id' => $client->id, 'service_id' => $group[0]->id, 'service_ids' => self::serviceIdsField($group), 'kind' => 'renewal',
                'to_email' => $client->email, 'subject' => $subject, 'body' => $body]);
            $where = [];
            foreach ($group as $x) $where[] = '(service_id=' . (int) $x->id . ' AND expiry_date=' . $db->quote($x->expiry_date) . ' AND offset_days=' . $offset . ' AND message_id=0)';
            $db->setQuery('UPDATE ' . $db->quoteName(self::T_SENT) . ' SET message_id=' . $id . ' WHERE ' . implode(' OR ', $where))->execute();
            if ($id) $queued++;
        }
        return $queued;
    }

    /**
     * Time of day (site time zone) from which the automatic renewal reminders are prepared, as
     * [hour, minute]; null = any time. Default 09:30.
     */
    public static function sendTime(): ?array
    {
        $raw = trim((string) self::setting('notify_send_time'));
        $saved = ComponentHelper::getParams('com_supportplans')->get('notify_send_time', null);
        if ($saved !== null && trim((string) $saved) === '') {
            return null; // explicitly cleared: send whenever the task runs
        }
        return preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $raw, $m) ? [(int) $m[1], (int) $m[2]] : [9, 30];
    }

    public static function sendTimeLabel(): string
    {
        $t = self::sendTime();
        return $t ? sprintf('%02d:%02d', $t[0], $t[1]) : '';
    }

    /** True from the send time of today until midnight (always true when no time is set). */
    /**
     * State of the automatic runs, for the settings: the scheduled task, the way Joomla triggers
     * it and, per day, when the automatic messages were queued and sent (local time).
     */
    public static function schedulerInfo(): array
    {
        $db = self::db();
        $out = ['task' => null, 'lazy' => true, 'webcron' => false, 'days' => []];
        try {
            $out['task'] = $db->setQuery($db->getQuery(true)->select('id, state, execution_rules, last_execution, next_execution, times_executed')
                ->from($db->quoteName('#__scheduler_tasks'))->where($db->quoteName('type') . ' = ' . $db->quote('supportplans.notify'))->order('state DESC, id ASC'), 0, 1)->loadObject() ?: null;
            $p = ComponentHelper::getParams('com_scheduler');
            $out['lazy'] = (bool) (int) $p->get('lazy_scheduler.enabled', 1);
            $out['webcron'] = (bool) (int) $p->get('webcron.enabled', 0);
        } catch (\Throwable $e) {
        }
        try {
            $rows = $db->setQuery($db->getQuery(true)->select('created, sent, manual')->from($db->quoteName(self::T_MESSAGES))
                ->where($db->quoteName('kind') . " IN ('renewal','invoice','greeting','siteupdate')")->where('created >= ' . $db->quote(gmdate('Y-m-d H:i:s', time() - 8 * 86400)))->order('created ASC'))->loadObjectList();
            $tz = self::tz();
            $loc = static fn($utc) => $utc ? (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone($tz) : null;
            foreach ($rows as $r) {
                $c = $loc($r->created);
                $d = $c->format('Y-m-d');
                if ((int) $r->manual) {
                    // Sent by hand: counted apart, not in the times of the automatic run.
                    $out['days'][$d]['manual'] = ($out['days'][$d]['manual'] ?? 0) + 1;
                    continue;
                }
                $x = &$out['days'][$d];
                $x['n'] = ($x['n'] ?? 0) + 1;
                $x['queued'] = $x['queued'] ?? $c->format('H:i');
                if ($r->sent && ($s = $loc($r->sent))) {
                    $x['first'] = isset($x['first']) && $x['first'] < $s->format('H:i') ? $x['first'] : $s->format('H:i');
                    $x['last'] = isset($x['last']) && $x['last'] > $s->format('H:i') ? $x['last'] : $s->format('H:i');
                }
                unset($x);
            }
            krsort($out['days']);
        } catch (\Throwable $e) {
        }
        return $out;
    }

    public static function sendTimeReached(): bool
    {
        $t = self::sendTime();
        if (!$t) {
            return true;
        }
        $now = new \DateTimeImmutable('now', self::tz());
        return (int) $now->format('G') * 60 + (int) $now->format('i') >= $t[0] * 60 + $t[1];
    }

    /**
     * Scheduled run: the renewal reminders that are due (from the send time of the day on; each
     * reminder is queued once, so later runs of the same day add nothing), then the queue, which
     * also sends reports and campaigns at any time. $force (the "now" button) ignores the time.
     */
    /* ================================================================ payment reminders */

    public static function invoice(int $id): ?object
    {
        $db = self::db();
        return $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName(self::T_INVOICES))->where('id=' . $id))->loadObject() ?: null;
    }

    /** Invoices, unpaid first (by next reminder), then paid (newest first). */
    public static function invoices(string $status = '', string $search = ''): array
    {
        $db = self::db();
        $q = $db->getQuery(true)->select('*')->from($db->quoteName(self::T_INVOICES))
            ->order("status='paid', CASE WHEN status='open' THEN next_send END ASC, invoice_date DESC, id DESC");
        if (isset(self::INVOICE_STATUSES[$status])) $q->where('status=' . $db->quote($status));
        if ($search !== '') {
            $like = $db->quote('%' . $db->escape($search, true) . '%', false);
            $q->where('(invoice_number LIKE ' . $like . ' OR email LIKE ' . $like . ' OR name LIKE ' . $like . ')');
        }
        return $db->setQuery($q)->loadObjectList();
    }

    /** [subject, html] of a payment reminder. */
    public static function buildInvoiceReminder(object $inv): array
    {
        // The language of the client of the invoice ($inv->lang: test messages).
        $prev = self::useLang(isset($inv->lang) ? (string) $inv->lang : self::clientByEmail((string) $inv->email));
        try {
            return self::buildInvoiceReminderIn($inv);
        } finally {
            self::useLang($prev);
        }
    }

    private static function buildInvoiceReminderIn(object $inv): array
    {
        $client = self::clientByEmail((string) $inv->email);
        $base = $client ?: (object) ['name' => (string) $inv->name, 'company' => '', 'email' => (string) $inv->email, 'salutation' => ''];
        $days = $inv->invoice_date ? max(0, -(int) self::daysUntil($inv->invoice_date)) : 0;
        $vars = self::clientVars($base) + [
            'invoice_number' => (string) $inv->invoice_number,
            'invoice_date'   => self::dateGr($inv->invoice_date),
            'amount'         => self::money((float) $inv->amount),
            'days'           => (string) $days,
            'reminder_no'    => (string) ((int) $inv->sends + 1),
            'name'           => (string) $inv->name,
        ];
        if (trim((string) $inv->name) !== '' && !$client) $vars['client_name'] = (string) $inv->name;
        $blocks = ['banks' => self::banksTable()];
        return [self::subject((string) self::setting('notify_invoice_subject'), $vars),
            self::wrap(self::renderText((string) self::setting('notify_invoice_body'), $vars, $blocks))];
    }

    /** Queues a reminder for an unpaid invoice and moves its next reminder. Returns the message id. */
    public static function queueInvoice(object $inv): int
    {
        if ($inv->status !== 'open' || !filter_var((string) $inv->email, FILTER_VALIDATE_EMAIL)) return 0;
        $client = self::clientByEmail((string) $inv->email);
        [$subject, $body] = self::buildInvoiceReminder($inv);
        $n = (int) $inv->sends + 1;
        $id = self::queue(['client_id' => $client ? (int) $client->id : 0, 'kind' => 'invoice', 'to_email' => (string) $inv->email,
            'subject' => $subject, 'body' => $body, 'ref' => 'invoice:' . (int) $inv->id . ':' . $n . ':' . self::now()]);
        if ($id) {
            $db = self::db();
            $next = self::addDays(self::today(), max(1, (int) $inv->interval_days));
            $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_INVOICES))
                ->set(['sends=' . $n, 'last_sent=' . $db->quote(self::now()), 'next_send=' . $db->quote($next), 'client_id=' . ($client ? (int) $client->id : 0)])
                ->where('id=' . (int) $inv->id))->execute();
        }
        return $id;
    }

    /** Automatic reminders: every unpaid invoice whose next reminder is due. */
    public static function queueInvoices(): int
    {
        $db = self::db();
        try {
            $rows = $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName(self::T_INVOICES))
                ->where("status='open'")->where('next_send IS NOT NULL')->where('next_send <= ' . $db->quote(self::today())))->loadObjectList();
        } catch (\Throwable $e) {
            return 0; // table not there yet (during an update)
        }
        $n = 0;
        foreach ($rows as $inv) {
            if (self::queueInvoice($inv)) $n++;
        }
        return $n;
    }

    /** Paid: no more reminders; the ones waiting in the queue are cancelled. */
    public static function invoicePaid(int $id, string $paidOn): void
    {
        $db = self::db();
        $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_INVOICES))
            ->set(["status='paid'", 'paid_on=' . $db->quote($paidOn ?: self::today()), 'next_send=NULL', 'modified=' . $db->quote(self::now())])->where('id=' . $id))->execute();
        self::cancelInvoiceQueue($id, 'Το παραστατικό εξοφλήθηκε.');
    }

    public static function cancelInvoiceQueue(int $id, string $reason): void
    {
        $db = self::db();
        $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_MESSAGES))
            ->set(["status='cancelled'", 'last_error=' . $db->quote($reason)])
            ->where("kind='invoice'")->where("status='queued'")->where('ref LIKE ' . $db->quote('invoice:' . $id . ':%')))->execute();
    }

    /** Sent reminders of an invoice (newest first). */
    public static function invoiceMessages(int $id): array
    {
        $db = self::db();
        return $db->setQuery($db->getQuery(true)->select('id, to_email, subject, status, created, sent, last_error')->from($db->quoteName(self::T_MESSAGES))
            ->where("kind='invoice'")->where('ref LIKE ' . $db->quote('invoice:' . $id . ':%'))->order('id DESC'))->loadObjectList();
    }

    public static function run(bool $force = false): array
    {
        $due = $force || self::sendTimeReached();
        $queued = self::queueScheduledCampaigns() + ($due ? self::queueRenewals() + self::queueInvoices() + self::queueNamedays() + Sites::autoDigest() : 0);
        [$sent, $failed] = self::processQueue();
        try {
            OfferHelper::saveParam('notify_last_run', self::now());
        } catch (\Throwable $e) {
        }
        // Scheduled runs are logged only when they did something (they run every few minutes).
        $app = Factory::getApplication();
        $isTask = !(method_exists($app, 'isClient') && $app->isClient('site') && $app->input->getCmd('task', '') !== '');
        if ($isTask && ($queued || $sent || $failed)) {
            Activity::write('Ουρά email', 'Αυτόματη εκτέλεση (Χρονοπρογραμματισμένη εργασία)', 0, '', [], $failed ? 'warning' : 'ok',
                sprintf('Νέα μηνύματα: %d · Εστάλησαν: %d · Απέτυχαν: %d', $queued, $sent, $failed), 'scheduler');
        }
        return ['queued' => $queued, 'sent' => $sent, 'failed' => $failed];
    }

    public static function sendTest(string $to, string $subject, string $body, string $senderType = ''): bool
    {
        $id = self::queue(['kind' => 'test', 'to_email' => $to, 'subject' => (preg_match('/[\x{0370}-\x{03FF}]/u', $subject) ? '[ΔΟΚΙΜΗ] ' : '[TEST] ') . $subject, 'body' => $body,
            'ref' => $senderType !== '' ? 'test-' . $senderType . ':' . bin2hex(random_bytes(6)) : '']);
        return $id > 0 && self::sendNow($id);
    }
}
