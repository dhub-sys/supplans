<?php
namespace Support\Component\Supportplans\Site\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;

/**
 * Συντήρηση sites: the websites of the clients with their CMS and extensions (and versions),
 * update rounds ("Joomla 6.2.0 → 6.2.1" on every site that has it) and the personalised
 * e-mail to every client whose site was updated.
 */
final class Sites
{
    public const T_SITES = '#__supportplans_sites';
    public const T_ITEMS = '#__supportplans_site_items';
    public const T_ROUNDS = '#__supportplans_update_rounds';
    public const T_UPDATES = '#__supportplans_site_updates';

    public const CMS = ['joomla' => 'Joomla', 'wordpress' => 'WordPress', 'other' => 'Άλλο'];
    public const STATUSES = ['active' => 'Ενεργό', 'inactive' => 'Ανενεργό'];
    public const ROUND_STATUSES = ['draft' => 'Πρόχειρο', 'logged' => 'Καταγράφηκε', 'sent' => 'Εστάλη άμεσα', 'applied' => 'Χωρίς ενημέρωση πελάτη'];
    public const MONTHS_EN = [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    public const MONTHS = [1 => 'Ιανουάριος', 'Φεβρουάριος', 'Μάρτιος', 'Απρίλιος', 'Μάιος', 'Ιούνιος', 'Ιούλιος', 'Αύγουστος', 'Σεπτέμβριος', 'Οκτώβριος', 'Νοέμβριος', 'Δεκέμβριος'];

    private static function db()
    {
        return Factory::getContainer()->get('DatabaseDriver');
    }

    /* ================================================================ values */

    /**
     * "https://www.Example.gr/" -> "www.example.gr". A site in a sub folder keeps it
     * ("example.gr/2024/" -> "example.gr/2024"): it is another installation.
     */
    public static function domain(string $v): string
    {
        $v = strtolower(trim($v));
        $v = (string) preg_replace('#^[a-z]+://#', '', $v);
        $v = (string) preg_replace('#[?\#].*$#', '', $v);
        $v = (string) preg_replace('#/+#', '/', $v);
        [$host, $path] = array_pad(explode('/', $v, 2), 2, '');
        $host = rtrim($host, '.');
        $path = trim($path, '/');
        return $host . ($path !== '' ? '/' . $path : '');
    }

    public static function cmsKey(string $v): string
    {
        $v = strtolower(trim($v));
        if ($v === '') return '';
        if (strpos($v, 'joom') === 0) return 'joomla';
        if ($v === 'wp' || strpos($v, 'word') === 0) return 'wordpress';
        return isset(self::CMS[$v]) ? $v : 'other';
    }

    /** Name of the CMS item of a site ("Joomla", "WordPress"), '' for other systems. */
    public static function coreName(string $cms): string
    {
        return in_array($cms, ['joomla', 'wordpress'], true) ? self::CMS[$cms] : '';
    }

    public static function isVersion(string $v): bool
    {
        return (bool) preg_match('/^v?\d+(\.\d+)*([.\-+ ]?[a-z0-9.]+)?$/i', trim($v));
    }

    /** -1 / 0 / 1; version numbers are compared as versions, anything else as text. */
    public static function vcmp(string $a, string $b): int
    {
        $a = ltrim(trim($a), 'vV');
        $b = ltrim(trim($b), 'vV');
        if (self::isVersion($a) && self::isVersion($b)) {
            return version_compare($a, $b);
        }
        return strcasecmp($a, $b) <=> 0;
    }

    /** "Name | 1.2.3" (or tab / ";" separated, or "Name 1.2.3") per line -> [[name, version], …] */
    public static function parseItems(string $text): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, '#') === 0) continue;
            $parts = preg_split('/\s*[|\t;]\s*/u', $line);
            if (count($parts) >= 2) {
                [$name, $version] = [trim($parts[0]), trim($parts[1])];
            } elseif (preg_match('/^(.*\S)\s+v?(\d+(?:\.\d+)+\S*)$/u', $line, $m)) {
                [$name, $version] = [trim($m[1]), $m[2]];
            } else {
                [$name, $version] = [$line, ''];
            }
            if ($name !== '') {
                $out[mb_strtolower($name)] = [mb_substr($name, 0, 190), mb_substr($version, 0, 50)];
            }
        }
        return array_values($out);
    }

    /* ================================================================ sites */

    public static function site(int $id): ?object
    {
        $db = self::db();
        return $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName(self::T_SITES))->where('id=' . $id))->loadObject() ?: null;
    }

    public static function siteByDomain(string $domain): ?object
    {
        $db = self::db();
        return $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName(self::T_SITES))->where('domain=' . $db->quote(self::domain($domain))))->loadObject() ?: null;
    }

    /** Sites with their client, CMS version and number of extensions. */
    public static function sites(string $search = '', string $cms = '', int $clientId = 0): array
    {
        $db = self::db();
        $i = $db->quoteName(self::T_ITEMS);
        $q = $db->getQuery(true)
            ->select('s.*, c.name AS client_name, c.company AS client_company, c.email AS client_email, c.status AS client_status')
            ->select("(SELECT version FROM $i WHERE site_id=s.id AND is_core=1 LIMIT 1) AS cms_version")
            ->select("(SELECT COUNT(*) FROM $i WHERE site_id=s.id AND is_core=0) AS items")
            ->from($db->quoteName(self::T_SITES, 's'))
            ->join('LEFT', $db->quoteName(Notify::T_CLIENTS, 'c') . ' ON c.id=s.client_id')
            ->order('s.domain ASC');
        if ($search !== '') {
            $like = $db->quote('%' . $db->escape($search, true) . '%', false);
            $q->where("(s.domain LIKE $like OR c.name LIKE $like OR c.company LIKE $like OR c.email LIKE $like OR EXISTS (SELECT 1 FROM $i x WHERE x.site_id=s.id AND x.name LIKE $like))");
        }
        if (isset(self::CMS[$cms])) $q->where('s.cms=' . $db->quote($cms));
        if ($clientId > 0) $q->where('s.client_id=' . $clientId);
        if ($clientId === -1) $q->where('s.client_id=0');
        return $db->setQuery($q)->loadObjectList();
    }

    /** Items of a site: the CMS first, then the extensions by name. */
    public static function items(int $siteId): array
    {
        $db = self::db();
        return $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName(self::T_ITEMS))
            ->where('site_id=' . $siteId)->order('is_core DESC, name ASC'))->loadObjectList();
    }

    public static function hasItem(int $siteId, string $name): bool
    {
        $db = self::db();
        return (bool) $db->setQuery($db->getQuery(true)->select('id')->from($db->quoteName(self::T_ITEMS))
            ->where('site_id=' . $siteId)->where('LOWER(name)=' . $db->quote(mb_strtolower(trim($name)))))->loadResult();
    }

    /** Sets the version of one item of a site (adds it when missing). */
    /**
     * Versions of the sites in line with their history: an item gets the new version of its
     * latest recorded update when it is older ($force: also when it differs, e.g. a typo
     * "5.5.6" for "5.0.56"). Returns the items changed.
     */
    public static function syncVersions(?array $siteIds = null, bool $force = false): int
    {
        $db = self::db();
        $u = $db->quoteName(self::T_UPDATES);
        $in = $siteIds !== null ? 'site_id IN (' . (implode(',', array_map('intval', $siteIds)) ?: '0') . ')' : '';
        $rows = $db->setQuery("SELECT site_id, name, new_version FROM $u" . ($in !== '' ? " WHERE $in" : '') . ' ORDER BY created ASC, id ASC')->loadObjectList();
        if (!$rows) return 0;
        $latest = [];
        foreach ($rows as $r) {
            $latest[(int) $r->site_id . '|' . mb_strtolower(trim($r->name))] = (string) $r->new_version;
        }
        $q = $db->getQuery(true)->select('id, site_id, name, version')->from($db->quoteName(self::T_ITEMS));
        if ($in !== '') $q->where($in);
        $n = 0;
        foreach ($db->setQuery($q)->loadObjectList() as $it) {
            $want = $latest[(int) $it->site_id . '|' . mb_strtolower(trim($it->name))] ?? null;
            $cur = trim((string) $it->version);
            if ($want === null || $cur === $want) continue;
            if (!$force && $cur !== '' && self::vcmp($cur, $want) >= 0) continue;
            $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_ITEMS))->set('version=' . $db->quote($want))->where('id=' . (int) $it->id))->execute();
            $n++;
        }
        return $n;
    }

    /**
     * Items whose version differs from their latest recorded update, grouped:
     * [key => ['name', 'cur', 'want', 'items' => [item id => site id]]], largest groups first.
     */
    public static function versionDiffs(): array
    {
        $db = self::db();
        $latest = [];
        foreach ($db->setQuery('SELECT site_id, name, new_version FROM ' . $db->quoteName(self::T_UPDATES) . ' ORDER BY created ASC, id ASC')->loadObjectList() as $r) {
            $latest[(int) $r->site_id . '|' . mb_strtolower(trim($r->name))] = (string) $r->new_version;
        }
        $out = [];
        foreach ($db->setQuery($db->getQuery(true)->select('id, site_id, name, version')->from($db->quoteName(self::T_ITEMS)))->loadObjectList() as $it) {
            $want = $latest[(int) $it->site_id . '|' . mb_strtolower(trim($it->name))] ?? null;
            $cur = trim((string) $it->version);
            if ($want === null || $cur === $want) continue;
            $k = md5(mb_strtolower(trim($it->name)) . '|' . $cur . '|' . $want);
            $out[$k] = $out[$k] ?? ['name' => (string) $it->name, 'cur' => $cur, 'want' => $want, 'items' => []];
            $out[$k]['items'][(int) $it->id] = (int) $it->site_id;
        }
        uasort($out, static fn($a, $b) => count($b['items']) <=> count($a['items']) ?: strcasecmp($a['name'], $b['name']));
        return $out;
    }

    /** Sets the versions of the chosen groups of versionDiffs() to their recorded version. */
    public static function fixDiffs(array $keys): int
    {
        $db = self::db();
        $n = 0;
        foreach (self::versionDiffs() as $k => $g) {
            if (!in_array($k, $keys, true)) continue;
            $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_ITEMS))->set('version=' . $db->quote($g['want']))
                ->where('id IN (' . implode(',', array_keys($g['items'])) . ')'))->execute();
            $n += count($g['items']);
        }
        return $n;
    }

    public static function setItem(int $siteId, string $name, string $version, bool $core = false): void
    {
        $db = self::db();
        $name = trim($name);
        if ($name === '') return;
        $id = (int) $db->setQuery($db->getQuery(true)->select('id')->from($db->quoteName(self::T_ITEMS))
            ->where('site_id=' . $siteId)->where('LOWER(name)=' . $db->quote(mb_strtolower($name))))->loadResult();
        $now = Notify::now();
        if ($id) {
            $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_ITEMS))
                ->set(['version=' . $db->quote(mb_substr(trim($version), 0, 50)), 'is_core=' . ($core ? 1 : 0), 'modified=' . $db->quote($now)])->where('id=' . $id))->execute();
            return;
        }
        $o = (object) ['site_id' => $siteId, 'name' => mb_substr($name, 0, 190), 'version' => mb_substr(trim($version), 0, 50), 'is_core' => $core ? 1 : 0, 'modified' => $now];
        $db->insertObject(self::T_ITEMS, $o);
    }

    /** CMS item of a site: "Joomla 6.2.0"; a change of CMS removes the item of the old one. */
    public static function setCore(int $siteId, string $cms, string $version): void
    {
        $db = self::db();
        $core = self::coreName($cms);
        $where = 'site_id=' . $siteId . ' AND is_core=1' . ($core !== '' ? ' AND LOWER(name)<>' . $db->quote(mb_strtolower($core)) : '');
        $db->setQuery($db->getQuery(true)->delete($db->quoteName(self::T_ITEMS))->where($where))->execute();
        if ($core !== '' && trim($version) !== '') {
            self::setItem($siteId, $core, $version, true);
        }
    }

    /** Replaces the extensions of a site with the given list ([[name, version], …]). */
    public static function replaceItems(int $siteId, array $items): void
    {
        $db = self::db();
        $keep = [];
        foreach ($items as [$name, $version]) {
            self::setItem($siteId, $name, $version);
            $keep[] = $db->quote(mb_strtolower($name));
        }
        $q = $db->getQuery(true)->delete($db->quoteName(self::T_ITEMS))->where('site_id=' . $siteId)->where('is_core=0');
        if ($keep) $q->where('LOWER(name) NOT IN (' . implode(',', $keep) . ')');
        $db->setQuery($q)->execute();
    }

    public static function deleteSite(int $id): void
    {
        $db = self::db();
        foreach ([self::T_ITEMS, self::T_UPDATES] as $t) {
            $db->setQuery($db->getQuery(true)->delete($db->quoteName($t))->where('site_id=' . $id))->execute();
        }
        $db->setQuery($db->getQuery(true)->delete($db->quoteName(self::T_SITES))->where('id=' . $id))->execute();
    }

    /** Updates applied to a site (newest first). */
    public static function history(int $siteId, int $limit = 200): array
    {
        $db = self::db();
        return $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName(self::T_UPDATES))
            ->where('site_id=' . $siteId)->order('created DESC, id ASC'), 0, $limit)->loadObjectList();
    }

    /* ================================================================ inventory */

    /**
     * Every CMS and extension in use: lower name => [name, core, sites, cms => [cms => n], versions => [v => n]].
     * The CMS first, then the extensions used by most sites.
     */
    public static function inventory(): array
    {
        $db = self::db();
        $rows = $db->setQuery($db->getQuery(true)->select('i.name, i.version, i.is_core, s.cms')
            ->from($db->quoteName(self::T_ITEMS, 'i'))->join('INNER', $db->quoteName(self::T_SITES, 's') . ' ON s.id=i.site_id')
            ->where("s.status='active'"))->loadObjectList();
        $inv = [];
        foreach ($rows as $r) {
            $k = mb_strtolower(trim($r->name));
            if (!isset($inv[$k])) $inv[$k] = ['name' => trim($r->name), 'core' => false, 'sites' => 0, 'cms' => [], 'versions' => []];
            $inv[$k]['core'] = $inv[$k]['core'] || (int) $r->is_core === 1;
            $inv[$k]['sites']++;
            $inv[$k]['cms'][$r->cms] = ($inv[$k]['cms'][$r->cms] ?? 0) + 1;
            $v = trim((string) $r->version) !== '' ? trim((string) $r->version) : '—';
            $inv[$k]['versions'][$v] = ($inv[$k]['versions'][$v] ?? 0) + 1;
        }
        foreach ($inv as &$x) {
            uksort($x['versions'], static fn($a, $b) => self::vcmp((string) $b, (string) $a));
        }
        unset($x);
        uasort($inv, static fn($a, $b) => [$b['core'], $b['sites'], mb_strtolower($a['name'])] <=> [$a['core'], $a['sites'], mb_strtolower($b['name'])]);
        return $inv;
    }

    /* ================================================================ update rounds */

    /**
     * Which site gets which update: $entries [[n => name, o => old version or '', v => new], …].
     * A site is included for an entry when it has the item, its version is older than the new
     * one (or different, for versions that are not numbers) and, when given, equal to the old one.
     * Returns the plan: [[s => site id, m => 1 (send e-mail), u => [[n, o, v, on], …]], …]
     */
    public static function plan(array $entries): array
    {
        $db = self::db();
        $byName = [];
        foreach ($entries as $e) {
            $byName[mb_strtolower($e['n'])] = $e;
        }
        if (!$byName) return [];
        $names = implode(',', array_map([$db, 'quote'], array_keys($byName)));
        $rows = $db->setQuery($db->getQuery(true)->select('i.site_id, i.name, i.version')
            ->from($db->quoteName(self::T_ITEMS, 'i'))->join('INNER', $db->quoteName(self::T_SITES, 's') . ' ON s.id=i.site_id')
            ->where("s.status='active'")->where("LOWER(i.name) IN ($names)")->order('s.domain ASC'))->loadObjectList();
        $plan = [];
        foreach ($rows as $r) {
            $e = $byName[mb_strtolower($r->name)];
            $cur = trim((string) $r->version);
            if ($e['o'] !== '' && strcasecmp($cur, $e['o']) !== 0) continue;
            if ($cur !== '' && self::vcmp($cur, $e['v']) >= 0) continue;
            $sid = (int) $r->site_id;
            $plan[$sid] = $plan[$sid] ?? ['s' => $sid, 'm' => 1, 'u' => []];
            $plan[$sid]['u'][] = ['n' => $e['n'], 'o' => $cur, 'v' => $e['v'], 'on' => 1];
        }
        // In the order of the entries (the CMS first).
        $order = array_flip(array_keys($byName));
        foreach ($plan as &$p) {
            usort($p['u'], static fn($a, $b) => $order[mb_strtolower($a['n'])] <=> $order[mb_strtolower($b['n'])]);
        }
        unset($p);
        return array_values($plan);
    }

    public static function round(int $id): ?object
    {
        $db = self::db();
        $r = $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName(self::T_ROUNDS))->where('id=' . $id))->loadObject();
        if (!$r) return null;
        $r->entriesList = json_decode((string) $r->entries, true) ?: [];
        $r->planList = json_decode((string) $r->plan, true) ?: [];
        return $r;
    }

    public static function rounds(): array
    {
        $db = self::db();
        return $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName(self::T_ROUNDS))->order('created DESC'), 0, 300)->loadObjectList();
    }

    /** Plan rows with their site and client objects (rows whose site was deleted are left out). */
    public static function planRows(object $round): array
    {
        $out = [];
        foreach ($round->planList as $i => $p) {
            $site = self::site((int) $p['s']);
            if (!$site) continue;
            $out[] = ['i' => $i, 'p' => $p, 'site' => $site, 'client' => $site->client_id ? Notify::client((int) $site->client_id) : null];
        }
        return $out;
    }

    /**
     * The message a row of a round belongs to: [client or null, groups] — all the sites of the same
     * client in the round with checked updates (sites without a client: that site alone).
     */
    public static function rowMessage(array $planRows, int $index): array
    {
        $row = null;
        foreach ($planRows as $r) {
            if ($r['i'] === $index) $row = $r;
        }
        if (!$row) return [null, []];
        $cid = $row['client'] ? (int) $row['client']->id : 0;
        $groups = [];
        foreach ($planRows as $r) {
            $same = $cid ? ($r['client'] && (int) $r['client']->id === $cid) : $r['i'] === $index;
            $updates = array_values(array_filter($r['p']['u'], static fn($u) => !empty($u['on'])));
            if ($same && $updates && ($r['i'] === $index || !empty($r['p']['m']))) $groups[] = ['site' => $r['site'], 'updates' => $updates];
        }
        return [$row['client'], $groups];
    }

    /** E-mail table of the updates: Ενημέρωση | Προηγούμενη έκδοση | Νέα έκδοση. */
    public static function updatesTable(array $updates, int $sites = 1): string
    {
        if (!$updates) return '';
        $dated = isset($updates[0]['d']);
        // The CMS first (Joomla / WordPress), then the plugins; by date inside each part.
        $updates = self::coreFirst($updates);
        $hasCore = self::isCore($updates[0]['n']);
        $b = Notify::brandColors();
        $font = Notify::fontStack();
        $cell = 'padding:9px 12px;font-family:' . $font . ';font-size:14px;line-height:20px;mso-line-height-rule:exactly;border-top:1px solid #eef0f4;text-align:left;vertical-align:top;';
        $head = 'padding:9px 12px;font-family:' . $font . ';font-size:13px;line-height:18px;background:' . $b['accent'] . ';color:' . $b['secondary'] . ';font-weight:bold;text-align:left;';
        $html = '<table class="sp-n-data" role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:separate;border-spacing:0;margin:14px 0;border:1px solid #e4e7ec;border-radius:8px;overflow:hidden;">'
            . '<tr>' . ($dated ? '<th style="' . $head . '">' . Notify::t('Ημερομηνία') . '</th>' : '') . '<th style="' . $head . '">' . Notify::t('Ενημέρωση') . '</th><th style="' . $head . '">' . Notify::t('Προηγούμενη έκδοση') . '</th><th style="' . $head . '">' . Notify::t('Νέα έκδοση') . '</th></tr>';
        $e = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $prev = null;
        $part = null;
        $cols = $dated ? 4 : 3;
        $section = 'padding:8px 12px;font-family:' . $font . ';font-size:13px;line-height:18px;font-weight:bold;color:#344054;background:#f2f4f7;border-top:1px solid #e4e7ec;text-align:left;';
        foreach ($updates as $u) {
            // With a CMS update: a heading for the CMS part and one for the plugins.
            $core = self::isCore($u['n']);
            if ($hasCore && $core !== $part) {
                $html .= '<tr><td colspan="' . $cols . '" style="' . $section . '">' . $e($core ? Notify::t('Πλατφόρμα - CMS: ') . self::coreLabel($u['n']) : Notify::t('Plugins & επεκτάσεις')) . '</td></tr>';
                $part = $core;
                $prev = null;
            }
            // The date once per day: the rows of a day read as one block of work.
            $date = $dated ? ($u['d'] !== $prev ? Notify::dateGr($u['d']) : '') : null;
            $sep = $dated && $u['d'] !== $prev && $prev !== null ? 'border-top:2px solid #e4e7ec;' : '';
            $prev = $dated ? $u['d'] : null;
            $html .= '<tr>' . ($dated ? '<td style="' . $cell . $sep . 'white-space:nowrap;color:#475467;">' . $e($date) . '</td>' : '')
                . '<td style="' . $cell . $sep . '"><strong>' . $e($u['n']) . '</strong></td>'
                . '<td style="' . $cell . $sep . 'color:#667085;">' . $e(($u['o'] ?? '') !== '' ? $u['o'] : '—') . '</td>'
                . '<td style="' . $cell . $sep . '"><strong style="color:#067647;">' . $e($u['v']) . '</strong></td></tr>';
        }
        if ($dated && (count($updates) > 1 || $sites > 1)) {
            $days = count(array_unique(array_column($updates, 'd')));
            $n = count($updates);
            // One list for several sites: the total is per site × sites.
            $word = Notify::t($n === 1 ? 'ενημέρωση' : 'ενημερώσεις');
            $total = $sites > 1
                ? $n . ' ' . $word . ' × ' . $sites . ' ' . Notify::t('ιστοσελίδες') . ' = <strong>' . ($n * $sites) . ' ' . Notify::t('ενημερώσεις') . '</strong>'
                : '<strong>' . $n . ' ' . $word . '</strong>';
            $html .= '<tr><td colspan="' . $cols . '" style="' . $cell . 'background:#f9fafb;color:#475467;font-size:13px;">' . Notify::t('Σύνολο') . ': ' . $total
                . ($days > 1 ? ', ' . Notify::t('σε') . ' ' . $days . ' ' . Notify::t('ημερομηνίες') : '') . '</td></tr>';
        }
        return $html . '</table>';
    }

    /** Joomla / WordPress (the CMS itself). */
    public static function isCore(string $name): bool
    {
        return in_array(mb_strtolower(trim($name)), ['joomla', 'wordpress', 'joomla!'], true);
    }

    public static function coreLabel(string $name): string
    {
        return strpos(mb_strtolower($name), 'word') === 0 ? 'WordPress' : 'Joomla';
    }

    /** The CMS updates first, then the rest; the order inside each part is kept (by date). */
    public static function coreFirst(array $updates): array
    {
        $core = array_values(array_filter($updates, static fn($u) => self::isCore($u['n'])));
        $rest = array_values(array_filter($updates, static fn($u) => !self::isCore($u['n'])));
        return array_merge($core, $rest);
    }

    /** "Joomla 6.2.0 → Joomla 6.2.1" lines (plain text, e.g. for {updates_text}). */
    public static function updatesText(array $updates): string
    {
        return implode("\n", array_map(static fn($u) => ($u['o'] !== '' ? $u['n'] . ' ' . $u['o'] . ' → ' : '') . $u['n'] . ' ' . $u['v'], $updates));
    }

    /** "acme.gr", "acme.gr και shop.acme.gr", "a.gr, b.gr και c.gr", "5 ιστοσελίδες". */
    public static function siteList(array $domains): string
    {
        $domains = array_values($domains);
        if (count($domains) > 3) return count($domains) . ' ' . Notify::t('ιστοσελίδες');
        if (count($domains) < 2) return (string) ($domains[0] ?? '');
        return implode(', ', array_slice($domains, 0, -1)) . Notify::t(' και ') . end($domains);
    }

    /**
     * Sites with the same updates (same items, same new versions) become one group: one list for
     * 2022.event.gr, 2023.event.gr and 2024.event.gr. Different old versions are joined ("6.1.4 / 6.2.0").
     * Returns [[sites => [site, …], updates => […]], …] in the order of the first site.
     */
    public static function mergeGroups(array $groups): array
    {
        $out = [];
        foreach ($groups as $g) {
            $sig = array_map(static fn($u) => ($u['d'] ?? '') . ':' . mb_strtolower($u['n']) . '=' . mb_strtolower($u['v']), $g['updates']);
            sort($sig);
            $k = implode('|', $sig);
            if (!isset($out[$k])) {
                $out[$k] = ['sites' => [], 'updates' => array_map(static fn($u) => $u + ['olds' => []], $g['updates'])];
            }
            $out[$k]['sites'][] = $g['site'];
            foreach ($out[$k]['updates'] as &$u) {
                foreach ($g['updates'] as $x) {
                    if (strcasecmp($x['n'], $u['n']) === 0 && strcasecmp($x['v'], $u['v']) === 0 && ($x['d'] ?? '') === ($u['d'] ?? '')
                        && (string) $x['o'] !== '' && !in_array((string) $x['o'], $u['olds'], true)) $u['olds'][] = (string) $x['o'];
                }
            }
            unset($u);
        }
        foreach ($out as &$m) {
            foreach ($m['updates'] as &$u) {
                usort($u['olds'], static fn($a, $b) => self::vcmp($a, $b));
                $u['o'] = implode(' / ', $u['olds']);
            }
            unset($u);
        }
        unset($m);
        return array_values($out);
    }

    /**
     * The {updates} block: one table per group of sites with the same updates, with a heading
     * naming its sites (no heading when the message is about one site only).
     */
    public static function updatesBlock(array $groups): string
    {
        $html = '';
        $font = Notify::fontStack();
        $merged = self::mergeGroups($groups);
        foreach ($merged as $m) {
            if (count($groups) > 1) {
                $names = array_map(static fn($s) => htmlspecialchars((string) $s->domain, ENT_QUOTES, 'UTF-8'), $m['sites']);
                $cms = array_unique(array_filter(array_map(static fn($s) => $s->cms !== 'other' ? (self::CMS[$s->cms] ?? '') : '', $m['sites'])));
                $html .= '<p style="margin:18px 0 0;font-family:' . $font . ';font-size:15px;line-height:22px;"><strong>🌐 ' . implode(', ', $names) . '</strong>'
                    . ($cms ? ' <span style="color:#667085;font-size:13px;">· ' . implode(' / ', $cms) . (count($m['sites']) > 1 ? ' · ' . count($m['sites']) . ' ' . Notify::t('ιστοσελίδες με τις ίδιες ενημερώσεις') : '') . '</span>' : '') . '</p>';
            }
            $html .= self::updatesTable($m['updates'], count($m['sites']));
        }
        // Several sites: the grand total of the message.
        $sites = array_sum(array_map(static fn($m) => count($m['sites']), $merged));
        if ($sites > 1 && count($merged) > 1) {
            $all = array_sum(array_map(static fn($m) => count($m['updates']) * count($m['sites']), $merged));
            $html .= '<p style="margin:4px 0 16px;font-family:' . $font . ';font-size:15px;line-height:22px;">' . (Notify::en()
                ? 'In total, <strong>' . $all . ' updates</strong> were carried out on <strong>' . $sites . ' websites</strong>.'
                : 'Συνολικά πραγματοποιήθηκαν <strong>' . $all . ' ενημερώσεις</strong> σε <strong>' . $sites . ' ιστοσελίδες</strong>.') . '</p>';
        }
        return $html;
    }

    /**
     * [subject, html] of the message of a client: $groups [[site => object, updates => […]], …],
     * one section per site. $client->id 0 = preview.
     */
    public static function buildMessage(array $groups, object $client, string $period = ''): array
    {
        $prev = Notify::useLang($client);
        try {
            return self::buildMessageIn($groups, $client, $period);
        } finally {
            Notify::useLang($prev);
        }
    }

    private static function buildMessageIn(array $groups, object $client, string $period): array
    {
        $en = Notify::en();
        $domains = array_map(static fn($g) => (string) $g['site']->domain, $groups);
        $cms = array_unique(array_filter(array_map(static fn($g) => self::CMS[$g['site']->cms] ?? '', $groups)));
        $vars = Notify::clientVars($client) + [
            'site' => self::siteList($domains),
            // "στην ιστοσελίδα σας acme.gr" / "στις ιστοσελίδες σας" (each one has its heading).
            'site_phrase' => $en
                ? (count($domains) > 1 ? 'on your websites' : 'on your website ' . ($domains[0] ?? ''))
                : (count($domains) > 1 ? 'στις ιστοσελίδες σας' : 'στην ιστοσελίδα σας ' . ($domains[0] ?? '')),
            'site_of' => $en ? (count($domains) > 1 ? 'your websites' : 'your website') : (count($domains) > 1 ? 'των ιστοσελίδων σας' : 'της ιστοσελίδας σας'),
            // "του Joomla και των plugins" / "των plugins": what was updated.
            'updates_scope' => (static function () use ($groups, $en): string {
                $cores = [];
                foreach ($groups as $g) foreach ($g['updates'] as $u) if (self::isCore($u['n'])) $cores[self::coreLabel($u['n'])] = true;
                $hasExt = false;
                foreach ($groups as $g) foreach ($g['updates'] as $u) if (!self::isCore($u['n'])) $hasExt = true;
                if ($en) {
                    $c = implode(' and ', array_keys($cores));
                    return $c !== '' ? $c . ($hasExt ? ' and the plugins' : '') : 'the plugins';
                }
                $c = implode(' και του ', array_keys($cores));
                return $c !== '' ? 'του ' . $c . ($hasExt ? ' και των plugins' : '') : 'των plugins';
            })(),
            'cms' => implode(' / ', $cms),
            'updates_count' => (string) array_sum(array_map(static fn($g) => count($g['updates']), $groups)),
            'period' => $period !== '' ? $period : Notify::dateGr(Notify::today()),
            'date' => Notify::dateGr(Notify::today()),
        ];
        $html = Notify::renderText((string) Notify::setting('notify_siteupdate_body'), $vars, ['updates' => self::updatesBlock($groups), 'banks' => Notify::banksTable()]);
        return [Notify::subject((string) Notify::setting('notify_siteupdate_subject'), $vars), Notify::wrap($html)];
    }

    /**
     * Applies a round: the checked updates become the versions of the sites (with history).
     * $mode 'log': kept for the monthly summary of every site with e-mail on; 'send': also a
     * message now (one per client, with all their sites); 'silent': no message ever.
     * Returns [sites updated, items updated, messages queued].
     */
    public static function applyRound(int $id, string $mode = 'log'): array
    {
        $db = self::db();
        $round = self::round($id);
        if (!$round || $round->status !== 'draft') return [0, 0, 0];
        // Claim it atomically: a double click cannot apply it twice.
        $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_ROUNDS))->set("status='applying'")->where('id=' . $id)->where("status='draft'"))->execute();
        if ($db->getAffectedRows() < 1) return [0, 0, 0];
        $now = Notify::now();
        // Date of the updates (may be in the past): noon of that day, local time.
        $when = !empty($round->update_date) ? self::localNoonUtc((string) $round->update_date) : $now;
        [$sites, $items, $messages] = [0, 0, 0];
        $byClient = [];
        foreach (self::planRows($round) as $row) {
            $updates = array_values(array_filter($row['p']['u'], static fn($u) => !empty($u['on'])));
            if (!$updates) continue;
            $site = $row['site'];
            $client = $row['client'];
            $inform = $mode !== 'silent' && !empty($row['p']['m']);
            $ids = [];
            foreach ($updates as $u) {
                $core = self::coreName((string) $site->cms);
                self::setItem((int) $site->id, $u['n'], $u['v'], $core !== '' && strcasecmp($core, $u['n']) === 0);
                $h = (object) ['round_id' => $id, 'site_id' => (int) $site->id, 'name' => $u['n'], 'old_version' => (string) $u['o'], 'new_version' => $u['v'],
                    'notify' => $inform ? 1 : 0, 'created' => $when];
                $db->insertObject(self::T_UPDATES, $h, 'id');
                $ids[] = (int) $h->id;
                $items++;
            }
            $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_SITES))->set('last_update=' . $db->quote($now))->where('id=' . (int) $site->id))->execute();
            $sites++;
            if ($mode === 'send' && $inform && $client && $client->status === 'active' && $site->status === 'active') {
                $cid = (int) $client->id;
                $byClient[$cid] = $byClient[$cid] ?? ['client' => $client, 'groups' => [], 'ids' => []];
                $byClient[$cid]['groups'][] = ['site' => $site, 'updates' => $updates];
                $byClient[$cid]['ids'] = array_merge($byClient[$cid]['ids'], $ids);
            }
        }
        foreach ($byClient as $cid => $c) {
            [$subject, $body] = self::buildMessage($c['groups'], $c['client'], Notify::dateGr(substr(self::localDate($when), 0, 10)));
            if (Notify::queue(['client_id' => $cid, 'kind' => 'siteupdate', 'ref' => 'siteupdate:' . $id . ':' . $cid,
                'to_email' => $c['client']->email, 'subject' => $subject, 'body' => $body])) {
                $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_UPDATES))->set('notified=' . $db->quote($now))->where('id IN (' . implode(',', $c['ids']) . ')'))->execute();
                $messages++;
            }
        }
        $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_ROUNDS))
            ->set(['status=' . $db->quote($mode === 'send' ? 'sent' : ($mode === 'silent' ? 'applied' : 'logged')), 'applied=' . $db->quote($now), 'sites=' . $sites, 'messages=' . $messages])
            ->where('id=' . $id))->execute();
        return [$sites, $items, $messages];
    }

    /* ================================================================ monthly summary */

    /** "Νοέμβριος 2026" when both dates are in the same month, else "01/10/2026 – 25/11/2026". */
    public static function periodLabel(string $fromYmd, string $toYmd): string
    {
        if (substr($fromYmd, 0, 7) === substr($toYmd, 0, 7)) {
            return (Notify::en() ? self::MONTHS_EN : self::MONTHS)[(int) substr($fromYmd, 5, 2)] . ' ' . substr($fromYmd, 0, 4);
        }
        return Notify::dateGr($fromYmd) . ' – ' . Notify::dateGr($toYmd);
    }

    /** periodLabel in the language of the client. */
    public static function periodFor($client, string $fromYmd, string $toYmd): string
    {
        $prev = Notify::useLang($client);
        try {
            return self::periodLabel($fromYmd, $toYmd);
        } finally {
            Notify::useLang($prev);
        }
    }

    public static function hasUpdate(int $siteId, string $name, string $new): bool
    {
        $db = self::db();
        return (bool) $db->setQuery($db->getQuery(true)->select('id')->from($db->quoteName(self::T_UPDATES))
            ->where('site_id=' . $siteId)->where('LOWER(name)=' . $db->quote(mb_strtolower(trim($name))))->where('new_version=' . $db->quote(trim($new))), 0, 1)->loadResult();
    }

    /**
     * Removes duplicate updates (same site, item and new version), keeping one: the one already
     * sent, else the one with a known previous version, else the oldest. Returns how many went.
     */
    public static function dedupeUpdates(): int
    {
        $db = self::db();
        $rows = $db->setQuery($db->getQuery(true)->select('id, site_id, name, old_version, new_version, notified')->from($db->quoteName(self::T_UPDATES))->order('id ASC'))->loadObjectList();
        $best = [];
        $drop = [];
        foreach ($rows as $u) {
            $k = $u->site_id . '|' . mb_strtolower($u->name) . '|' . $u->new_version;
            if (!isset($best[$k])) { $best[$k] = $u; continue; }
            $b = $best[$k];
            $score = static fn($x) => [$x->notified ? 1 : 0, (string) $x->old_version !== '' ? 1 : 0, -(int) $x->id];
            if ($score($u) > $score($b)) { $drop[] = (int) $b->id; $best[$k] = $u; } else { $drop[] = (int) $u->id; }
        }
        foreach (array_chunk($drop, 500) as $ids) {
            $db->setQuery($db->getQuery(true)->delete($db->quoteName(self::T_UPDATES))->where('id IN (' . implode(',', $ids) . ')'))->execute();
        }
        return count($drop);
    }

    /** Undo of a logged round / import: its updates not sent yet leave the history (versions stay). */
    public static function undoRound(int $id): int
    {
        $db = self::db();
        $db->setQuery($db->getQuery(true)->delete($db->quoteName(self::T_UPDATES))->where('round_id=' . $id)->where('notified IS NULL'))->execute();
        $n = (int) $db->getAffectedRows();
        $left = (int) $db->setQuery($db->getQuery(true)->select('COUNT(*)')->from($db->quoteName(self::T_UPDATES))->where('round_id=' . $id))->loadResult();
        if (!$left) {
            $db->setQuery($db->getQuery(true)->delete($db->quoteName(self::T_ROUNDS))->where('id=' . $id))->execute();
        }
        return $n;
    }

    /**
     * Updates not sent yet with an unknown previous version, grouped: [[name, new, count, guess], …].
     * guess: the new version with its last number minus one (28.9 -> 28.8), '' when it ends in 0.
     */
    public static function missingPrevious(): array
    {
        $db = self::db();
        $rows = $db->setQuery($db->getQuery(true)->select('MIN(name) AS name, new_version, COUNT(*) AS n')->from($db->quoteName(self::T_UPDATES))
            ->where("old_version=''")->where('notified IS NULL')->where('notify=1')->group('LOWER(name), new_version')->order('MIN(name) ASC, new_version ASC'))->loadObjectList();
        $out = [];
        foreach ($rows as $r) {
            $guess = '';
            if (preg_match('/^(.*?)(\d+)$/', (string) $r->new_version, $m) && (int) $m[2] > 0) {
                $guess = $m[1] . str_pad((string) ((int) $m[2] - 1), strlen($m[2]) > 1 && $m[2][0] === '0' ? strlen($m[2]) : 1, '0', STR_PAD_LEFT);
            }
            $out[] = [(string) $r->name, (string) $r->new_version, (int) $r->n, $guess];
        }
        return $out;
    }

    /** Sets the previous version of every not sent update of an item to a new version that has none. */
    public static function fillPrevious(string $name, string $new, string $old): int
    {
        $db = self::db();
        $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_UPDATES))->set('old_version=' . $db->quote(mb_substr(trim($old), 0, 50)))
            ->where('LOWER(name)=' . $db->quote(mb_strtolower(trim($name))))->where('new_version=' . $db->quote(trim($new)))
            ->where("old_version=''")->where('notified IS NULL'))->execute();
        return (int) $db->getAffectedRows();
    }

    /** UTC datetime of 12:00 local time of a day (a date without time). */
    public static function localNoonUtc(string $ymd): string
    {
        return (new \DateTimeImmutable($ymd . ' 12:00:00', Notify::tz()))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /**
     * History of updates from Excel / CSV: Ημερομηνία | Site | Στοιχείο | Από έκδοση | Νέα έκδοση.
     * An empty Site = every active site with that item (that reached at least the "Από έκδοση"). The updates
     * are recorded with their date (for the summary) and the site gets the new version when it
     * has an older one; sites already at it keep it. Returns counts and errors.
     */
    public static function importUpdates(array $rows): array
    {
        $r = ['rows' => 0, 'updates' => 0, 'sites' => 0, 'round' => 0, 'dup' => 0, 'errors' => []];
        if (!$rows) {
            $r['errors'][] = 'Το αρχείο είναι κενό.';
            return $r;
        }
        $headerLine = array_key_first($rows);
        $headRow = (array) $rows[$headerLine];
        $cols = ['date' => ['ημερομηνια', 'date'], 'site' => ['site', 'domain', 'project'], 'item' => ['στοιχειο', 'extension', 'plugin', 'cms / extension', 'ονομα'],
            'old' => ['απο εκδοση', 'απο', 'παλια εκδοση', 'from'], 'new' => ['νεα εκδοση', 'σε', 'εκδοση', 'to', 'version']];
        $map = [];
        foreach ($rows[$headerLine] as $i => $h) {
            $h = self::normaliseHeader((string) $h);
            foreach ($cols as $k => $names) if (in_array($h, $names, true) && !isset($map[$k])) $map[$k] = $i;
        }
        unset($rows[$headerLine]);
        $heads = array_map(static fn($h) => self::normaliseHeader((string) $h), $headRow);
        if (in_array('cms', $heads, true) && !in_array('ημερομηνια', $heads, true)) {
            $r['errors'][] = 'Αυτό είναι το αρχείο των sites (Site · CMS · Extension · Έκδοση). Εισάγεται από «Sites → Εισαγωγή», όχι εδώ.';
            return $r;
        }
        foreach (['date' => 'Ημερομηνία', 'item' => 'Στοιχείο', 'new' => 'Νέα έκδοση'] as $k => $label) {
            if (!isset($map[$k])) {
                $r['errors'][] = 'Δεν βρέθηκε η στήλη «' . $label . '». Χρησιμοποιήστε το πρότυπο.';
                return $r;
            }
        }
        $db = self::db();
        $today = Notify::today();
        $now = Notify::now();
        $round = (object) ['title' => 'Εισαγωγή ιστορικού από Excel', 'entries' => '[]', 'plan' => '[]', 'status' => 'logged', 'sites' => 0, 'messages' => 0, 'created' => $now, 'modified' => $now, 'applied' => $now];
        $db->insertObject(self::T_ROUNDS, $round, 'id');
        $r['round'] = (int) $round->id;
        $touched = [];
        $entries = [];
        foreach ($rows as $line => $cells) {
            $get = static fn(string $k) => isset($map[$k]) ? trim((string) ($cells[$map[$k]] ?? '')) : '';
            if (implode('', array_map(static fn($c) => trim((string) $c), $cells)) === '') continue;
            $date = Xlsx::toDate($get('date'));
            $item = mb_substr($get('item'), 0, 190);
            $new = mb_substr(ltrim($get('new'), 'vV'), 0, 50);
            $old = mb_substr(ltrim($get('old'), 'vV'), 0, 50);
            if ($date === '' || $item === '' || $new === '') {
                $r['errors'][] = 'Γραμμή ' . $line . ': χρειάζονται Ημερομηνία (π.χ. 05/11/2026), Στοιχείο και Νέα έκδοση.';
                continue;
            }
            if ($date > $today) {
                $r['errors'][] = 'Γραμμή ' . $line . ': η ημερομηνία ' . Notify::dateGr($date) . ' είναι μελλοντική.';
                continue;
            }
            $domain = self::domain($get('site'));
            $q = $db->getQuery(true)->select('s.id, s.cms, i.version')->from($db->quoteName(self::T_SITES, 's'))
                ->join('INNER', $db->quoteName(self::T_ITEMS, 'i') . ' ON i.site_id=s.id AND LOWER(i.name)=' . $db->quote(mb_strtolower($item)))
                ->where("s.status='active'");
            if ($domain !== '') $q->where('s.domain=' . $db->quote($domain));
            $found = $db->setQuery($q)->loadObjectList();
            if (!$found) {
                $r['errors'][] = 'Γραμμή ' . $line . ': ' . ($domain !== '' ? 'το ' . $domain . ' δεν έχει' : 'κανένα site δεν έχει') . ' το «' . $item . '» (ελέγξτε το όνομα).';
                continue;
            }
            $r['rows']++;
            $when = self::localNoonUtc($date);
            foreach ($found as $f) {
                $cur = trim((string) $f->version);
                // The list of the sites often has the final versions already (5.5.5 after 5.5.3 → 5.5.4 →
                // 5.5.5): every site that reached at least the "Από έκδοση" gets the step recorded.
                // A site still older than it was not updated by this step.
                if ($old !== '' && $cur !== '' && self::vcmp($cur, $old) < 0) continue;
                $from = $old !== '' ? $old : (self::vcmp($cur, $new) < 0 ? $cur : '');
                // Already recorded (same site, item and new version, e.g. the file imported twice).
                if (self::hasUpdate((int) $f->id, $item, $new)) {
                    $r['dup']++;
                    continue;
                }
                $h = (object) ['round_id' => (int) $round->id, 'site_id' => (int) $f->id, 'name' => $item, 'old_version' => $from, 'new_version' => $new, 'notify' => 1, 'created' => $when];
                $db->insertObject(self::T_UPDATES, $h);
                if ($cur === '' || self::vcmp($cur, $new) < 0) {
                    $core = self::coreName((string) $f->cms);
                    self::setItem((int) $f->id, $item, $new, $core !== '' && strcasecmp($core, $item) === 0);
                }
                $touched[(int) $f->id] = true;
                $r['updates']++;
            }
            $entries[] = ['n' => $item, 'o' => $old, 'v' => $new];
        }
        $r['sites'] = count($touched);
        if ($touched) self::syncVersions(array_keys($touched));
        // «Τελευταία ενημέρωση» of the sites: their latest recorded update.
        if ($touched) {
            $u = $db->quoteName(self::T_UPDATES);
            $db->setQuery('UPDATE ' . $db->quoteName(self::T_SITES) . " s SET s.last_update=(SELECT MAX(created) FROM $u WHERE site_id=s.id) WHERE s.id IN (" . implode(',', array_keys($touched)) . ')')->execute();
        }
        $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_ROUNDS))
            ->set(['sites=' . $r['sites'], 'entries=' . $db->quote(json_encode($entries, JSON_UNESCAPED_UNICODE))])->where('id=' . (int) $round->id))->execute();
        if (!$r['updates']) {
            $db->setQuery($db->getQuery(true)->delete($db->quoteName(self::T_ROUNDS))->where('id=' . (int) $round->id))->execute();
            $r['round'] = 0;
        }
        return $r;
    }

    /** Local date (Y-m-d) of a UTC datetime. */
    public static function localDate(string $utc): string
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(Notify::tz())->format('Y-m-d');
    }

    /**
     * Updates not yet sent to the clients (for the monthly summary), by site:
     * site id => [site, client, updates (every update with its date, oldest first), ids, from, to].
     * $untilUtc: only updates before this moment.
     */
    public static function pending(string $untilUtc = ''): array
    {
        $db = self::db();
        $q = $db->getQuery(true)->select('*')->from($db->quoteName(self::T_UPDATES))->where('notify=1')->where('notified IS NULL')->order('created ASC, id ASC');
        if ($untilUtc !== '') $q->where('created<' . $db->quote($untilUtc));
        $out = [];
        foreach ($db->setQuery($q)->loadObjectList() as $h) {
            $sid = (int) $h->site_id;
            if (!isset($out[$sid])) {
                $site = self::site($sid);
                if (!$site) continue;
                $out[$sid] = ['site' => $site, 'client' => $site->client_id ? Notify::client((int) $site->client_id) : null, 'items' => [], 'ids' => [], 'from' => '', 'to' => ''];
            }
            $d = self::localDate((string) $h->created);
            // Every update on its own row, with its date (5.5.3 → 5.5.4 on the 3rd, 5.5.4 → 5.5.5 on the 17th…).
            $out[$sid]['items'][] = ['n' => $h->name, 'o' => (string) $h->old_version, 'v' => (string) $h->new_version, 'd' => $d];
            $out[$sid]['ids'][] = (int) $h->id;
            $out[$sid]['from'] = $out[$sid]['from'] ?: $d;
            $out[$sid]['to'] = $d;
        }
        foreach ($out as &$p) {
            $p['updates'] = self::coreFirst(array_values($p['items']));
            unset($p['items']);
        }
        unset($p);
        uasort($out, static fn($a, $b) => strcmp($a['site']->domain, $b['site']->domain));
        return $out;
    }

    /**
     * Pending updates by client (one message each): client id => [client, groups (site, updates),
     * ids, from, to]. Sites without a client are under key 0 (they cannot be sent).
     */
    public static function pendingByClient(string $untilUtc = ''): array
    {
        $out = [];
        foreach (self::pending($untilUtc) as $p) {
            $cid = $p['client'] ? (int) $p['client']->id : 0;
            $out[$cid] = $out[$cid] ?? ['client' => $p['client'], 'groups' => [], 'ids' => [], 'from' => '', 'to' => ''];
            $out[$cid]['groups'][] = ['site' => $p['site'], 'updates' => $p['updates'], 'ids' => $p['ids']];
            $out[$cid]['ids'] = array_merge($out[$cid]['ids'], $p['ids']);
            $out[$cid]['from'] = $out[$cid]['from'] === '' || $p['from'] < $out[$cid]['from'] ? $p['from'] : $out[$cid]['from'];
            $out[$cid]['to'] = $p['to'] > $out[$cid]['to'] ? $p['to'] : $out[$cid]['to'];
        }
        uasort($out, static fn($a, $b) => strcasecmp($a['client'] ? Notify::clientLabel($a['client']) : '~', $b['client'] ? Notify::clientLabel($b['client']) : '~'));
        return $out;
    }

    /**
     * Sends the summary of the pending updates: one message per client with all their sites
     * (only $clientIds when given). Returns the number of queued messages. Clients that are not
     * active, and inactive sites, are left pending.
     */
    public static function sendDigest(?array $clientIds = null, string $untilUtc = ''): int
    {
        $db = self::db();
        $now = Notify::now();
        $n = 0;
        foreach (self::pendingByClient($untilUtc) as $cid => $c) {
            if (!$cid || ($clientIds !== null && !in_array($cid, $clientIds, true))) continue;
            if (!$c['client'] || $c['client']->status !== 'active') continue;
            $groups = array_values(array_filter($c['groups'], static fn($g) => $g['site']->status === 'active' && $g['updates']));
            if (!$groups) continue;
            $ids = [];
            foreach ($groups as $g) {
                $ids = array_merge($ids, $g['ids']);
            }
            $period = self::periodFor($c['client'], $c['from'], $c['to']);
            [$subject, $body] = self::buildMessage($groups, $c['client'], $period);
            $id = Notify::queue(['client_id' => $cid, 'kind' => 'siteupdate', 'ref' => 'sitedigest:' . $cid . ':' . gmdate('YmdHis') . ':' . bin2hex(random_bytes(3)),
                'to_email' => $c['client']->email, 'subject' => $subject, 'body' => $body]);
            if ($id && $ids) {
                $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_UPDATES))->set('notified=' . $db->quote($now))
                    ->where('id IN (' . implode(',', $ids) . ')'))->execute();
                $n++;
            }
        }
        return $n;
    }

    /** Pending updates of these clients kept out of the summary (they stay in the history of the sites). */
    public static function skipPending(array $clientIds): void
    {
        if (!$clientIds) return;
        $db = self::db();
        $sites = $db->setQuery($db->getQuery(true)->select('id')->from($db->quoteName(self::T_SITES))->where('client_id IN (' . implode(',', array_map('intval', $clientIds)) . ')'))->loadColumn();
        if (!$sites) return;
        $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_UPDATES))->set('notify=0')
            ->where('notified IS NULL')->where('site_id IN (' . implode(',', array_map('intval', $sites)) . ')'))->execute();
    }

    /** First moment (UTC) of the current local month. */
    public static function monthStartUtc(): string
    {
        return (new \DateTimeImmutable('first day of this month 00:00:00', Notify::tz()))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    public const FREQUENCIES = ['weekly' => 'Κάθε εβδομάδα', 'twice' => '2 φορές τον μήνα', 'monthly' => '1 φορά τον μήνα', 'quarterly' => 'Κάθε τρίμηνο', 'off' => 'Μόνο χειροκίνητα'];
    public const WEEKDAYS = [1 => 'Δευτέρα', 'Τρίτη', 'Τετάρτη', 'Πέμπτη', 'Παρασκευή', 'Σάββατο', 'Κυριακή'];
    private const WEEKDAYS_ACC = [1 => 'Δευτέρα', 'Τρίτη', 'Τετάρτη', 'Πέμπτη', 'Παρασκευή', 'Σάββατο', 'Κυριακή'];

    /** Frequency of the automatic summary (the old setting "day 0" = only by hand). */
    public static function frequency(): string
    {
        $f = (string) Notify::setting('notify_sitedigest_freq');
        if (!isset(self::FREQUENCIES[$f])) $f = 'monthly';
        if ($f !== 'weekly' && $f !== 'off' && (int) Notify::setting('notify_sitedigest_day') === 0) return 'off';
        return $f;
    }

    private static function dayOf(string $key, int $default, \DateTimeImmutable $now): int
    {
        // 31 = the last day of the month (28/29, 30 or 31).
        $day = max(1, min(31, (int) (Notify::setting($key) ?: $default)));
        return min($day, (int) $now->format('t'));
    }

    /**
     * The current period of the automatic summary: [key of the period, whether its day has come].
     * The summary is sent once per key ("2026-11" monthly, "2026-11-b" second half, "2026-W48", "2026-Q4").
     */
    public static function digestSlot(?\DateTimeImmutable $now = null): array
    {
        $now = $now ?: new \DateTimeImmutable('now', Notify::tz());
        $d = (int) $now->format('j');
        switch (self::frequency()) {
            case 'weekly':
                $wd = max(1, min(7, (int) (Notify::setting('notify_sitedigest_weekday') ?: 1)));
                return [$now->format('o-\WW'), (int) $now->format('N') >= $wd];
            case 'twice':
                $d1 = self::dayOf('notify_sitedigest_day', 1, $now);
                $d2 = max($d1 + 1, self::dayOf('notify_sitedigest_day2', 15, $now));
                return $d >= $d2 ? [$now->format('Y-m') . '-b', true] : [$now->format('Y-m'), $d >= $d1];
            case 'quarterly':
                $q = intdiv((int) $now->format('n') - 1, 3);
                $first = ((int) $now->format('n') - 1) % 3 === 0;
                return [$now->format('Y') . '-Q' . ($q + 1), !$first || $d >= self::dayOf('notify_sitedigest_day', 1, $now)];
            case 'off':
                return ['', false];
            default:
                return [$now->format('Y-m'), $d >= self::dayOf('notify_sitedigest_day', 1, $now)];
        }
    }

    /** "την 1η κάθε μήνα", "την 1η και 15η κάθε μήνα", "κάθε Δευτέρα", "την 1η κάθε τριμήνου", '' = only by hand. */
    public static function scheduleLabel(): string
    {
        $day = static fn(string $k, int $def) => max(1, min(31, (int) (Notify::setting($k) ?: $def)));
        $name = static fn(int $d) => $d >= 31 ? 'την τελευταία ημέρα' : 'την ' . $d . 'η';
        $d1 = $day('notify_sitedigest_day', 1);
        switch (self::frequency()) {
            case 'weekly': return 'κάθε ' . self::WEEKDAYS_ACC[max(1, min(7, (int) (Notify::setting('notify_sitedigest_weekday') ?: 1)))];
            case 'twice':
                $d2 = $day('notify_sitedigest_day2', 15);
                return $name($d1) . ' και ' . ($d2 >= 31 ? 'την τελευταία' : 'την ' . $d2 . 'η') . ' κάθε μήνα';
            case 'quarterly': return $name($d1) . ($d1 >= 31 ? ' του Ιανουαρίου, Απριλίου, Ιουλίου και Οκτωβρίου' : ' Ιανουαρίου, Απριλίου, Ιουλίου και Οκτωβρίου');
            case 'off': return '';
            default: return $name($d1) . ' κάθε μήνα';
        }
    }

    /** First moment (UTC) of today (local). */
    public static function todayStartUtc(): string
    {
        return (new \DateTimeImmutable('today 00:00:00', Notify::tz()))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /**
     * Automatic summary (from the scheduled run, at the send time): once per period of the
     * frequency, every client gets the updates recorded up to yesterday that were not sent yet.
     */
    public static function autoDigest(): int
    {
        [$key, $due] = self::digestSlot();
        // The period together with the schedule: a new schedule (e.g. from the 1st to the last day)
        // is a new slot, also within a month that already had a summary. Only updates not sent yet
        // go out, so no update is ever sent twice.
        $period = $key;
        if ($key !== '') $key .= '@' . self::frequency() . ':' . (int) Notify::setting('notify_sitedigest_day') . ':' . (int) Notify::setting('notify_sitedigest_day2') . ':' . (int) Notify::setting('notify_sitedigest_weekday');
        $last = (string) Notify::setting('notify_sitedigest_last');
        if ($key === '' || !$due || $last === $key) return 0;
        // Before v1.39.6 the slot was the period alone: it counts as sent when the last summary
        // went out on or after the day of the current schedule.
        if ($last === $period && strpos($last, '@') === false && self::legacySlotDone($period)) {
            try {
                OfferHelper::saveParam('notify_sitedigest_last', $key);
            } catch (\Throwable $e) {
            }
            return 0;
        }
        try {
            OfferHelper::saveParam('notify_sitedigest_last', $key);
        } catch (\Throwable $e) {
            return 0;
        }
        return self::sendDigest(null, self::todayStartUtc());
    }

    /** Whether the summary of $period (old slot without schedule) went out from the day of the current schedule on. */
    private static function legacySlotDone(string $period): bool
    {
        $db = self::db();
        $at = (string) $db->setQuery($db->getQuery(true)->select('MAX(created)')->from($db->quoteName(Notify::T_MESSAGES))
            ->where('ref LIKE ' . $db->quote('sitedigest:%'))->where('manual = 0'))->loadResult();
        if ($at === '') return false;
        $sent = (new \DateTimeImmutable($at, new \DateTimeZone('UTC')))->setTimezone(Notify::tz());
        $now = new \DateTimeImmutable('now', Notify::tz());
        switch (self::frequency()) {
            case 'monthly':
                return $sent->format('Y-m') === $now->format('Y-m') && (int) $sent->format('j') >= self::dayOf('notify_sitedigest_day', 1, $now);
            case 'twice':
                $d1 = self::dayOf('notify_sitedigest_day', 1, $now);
                $d2 = max($d1 + 1, self::dayOf('notify_sitedigest_day2', 15, $now));
                return $sent->format('Y-m') === $now->format('Y-m') && (int) $sent->format('j') >= (substr($period, -2) === '-b' ? $d2 : $d1);
            case 'weekly':
                $wd = max(1, min(7, (int) (Notify::setting('notify_sitedigest_weekday') ?: 1)));
                return $sent->format('o-\WW') === $now->format('o-\WW') && (int) $sent->format('N') >= $wd;
            default:
                return true;
        }
    }

    /* ================================================================ import / export */

    /** Header names of the Excel / CSV file (normalised, without accents). */
    public const SHEET_COLUMNS = [
        'email'   => ['email', 'e-mail', 'email πελατη'],
        'client'  => ['πελατης', 'ονοματεπωνυμο', 'client', 'name'],
        'site'    => ['site', 'domain', 'ιστοσελιδα', 'project', 'url'],
        'cms'     => ['cms'],
        'cms_ver' => ['εκδοση cms', 'cms version', 'εκδοση cms '],
        'item'    => ['extension', 'plugin', 'extension / plugin', 'στοιχειο', 'επεκταση'],
        'version' => ['εκδοση', 'version', 'εκδοση extension'],
    ];

    public static function normaliseHeader(string $h): string
    {
        $h = mb_strtolower(trim(str_replace(['*', "\xC2\xA0"], ['', ' '], $h)));
        $h = strtr($h, ['ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ϊ' => 'ι', 'ΐ' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ϋ' => 'υ', 'ΰ' => 'υ', 'ώ' => 'ω']);
        return trim(preg_replace('/\s+/u', ' ', $h));
    }

    /**
     * Imports rows (line => cells, the first is the header): one row per extension of a site.
     * Clients are found (or created) by e-mail, sites by domain; versions are set, nothing is removed.
     */
    public static function import(array $rows): array
    {
        $r = ['sn' => 0, 'su' => 0, 'cn' => 0, 'items' => 0, 'auto' => 0, 'noclient' => 0, 'errors' => []];
        if (!$rows) {
            $r['errors'][] = 'Το αρχείο είναι κενό.';
            return $r;
        }
        $headerLine = array_key_first($rows);
        $headRow = (array) $rows[$headerLine];
        $map = [];
        foreach ($rows[$headerLine] as $i => $h) {
            $h = self::normaliseHeader((string) $h);
            foreach (self::SHEET_COLUMNS as $key => $names) {
                if (in_array($h, $names, true) && !isset($map[$key])) $map[$key] = $i;
            }
        }
        unset($rows[$headerLine]);
        if (!isset($map['site'])) {
            $r['errors'][] = 'Γραμμή ' . $headerLine . ': δεν βρέθηκε η στήλη «Site». Χρησιμοποιήστε το πρότυπο Excel.';
            return $r;
        }
        // The file of the update history (Ημερομηνία … Νέα έκδοση) belongs to «Ιστορικό ενημερώσεων».
        $heads = array_map(static fn($h) => self::normaliseHeader((string) $h), $headRow);
        if (in_array('ημερομηνια', $heads, true) && in_array('νεα εκδοση', $heads, true) && !isset($map['cms'])) {
            $r['errors'][] = 'Αυτό είναι αρχείο ιστορικού ενημερώσεων (Ημερομηνία · Στοιχείο · Νέα έκδοση). Εισάγεται από «Ιστορικό ενημερώσεων → Εισαγωγή ενημερώσεων», όχι εδώ. Δεν άλλαξε τίποτα.';
            return $r;
        }
        $db = self::db();
        $seen = [];
        foreach ($rows as $line => $cells) {
            $get = static fn(string $k) => isset($map[$k]) ? trim((string) ($cells[$map[$k]] ?? '')) : '';
            $domain = self::domain($get('site'));
            if ($domain === '' && implode('', array_map('trim', array_map('strval', $cells))) === '') continue;
            if ($domain === '') {
                $r['errors'][] = 'Γραμμή ' . $line . ': λείπει το site.';
                continue;
            }
            $site = self::siteByDomain($domain);
            $email = strtolower($get('email'));
            $clientId = $site ? (int) $site->client_id : 0;
            if ($email !== '') {
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $r['errors'][] = 'Γραμμή ' . $line . ': μη έγκυρο email «' . $email . '».';
                    continue;
                }
                $client = Notify::clientByEmail($email);
                if (!$client) {
                    $now = Notify::now();
                    $o = (object) ['name' => mb_substr($get('client'), 0, 190), 'company' => '', 'email' => $email, 'status' => 'active', 'created' => $now, 'modified' => $now];
                    $db->insertObject(Notify::T_CLIENTS, $o, 'id');
                    $client = Notify::client((int) $o->id);
                    $r['cn']++;
                }
                $clientId = (int) $client->id;
            }
            // No e-mail: the client with a service for this domain (hosting, domain…), if any.
            if (!$site && !$clientId) {
                $clientId = self::clientForDomain($domain);
                if ($clientId) $r['auto']++;
            }
            $cms = self::cmsKey($get('cms'));
            $now = Notify::now();
            if (!$site) {
                $o = (object) ['client_id' => $clientId, 'domain' => $domain, 'cms' => $cms ?: 'other', 'status' => 'active', 'notes' => '', 'created' => $now, 'modified' => $now];
                $db->insertObject(self::T_SITES, $o, 'id');
                $site = self::site((int) $o->id);
                $r['sn']++;
                if (!$clientId) $r['noclient']++;
                $seen[$domain] = true;
            } elseif (!isset($seen[$domain])) {
                $seen[$domain] = true;
                $r['su']++;
            }
            $set = [];
            if ($clientId && $clientId !== (int) $site->client_id) $set[] = 'client_id=' . $clientId;
            if ($cms !== '' && $cms !== $site->cms) $set[] = 'cms=' . $db->quote($cms);
            if ($set) {
                $set[] = 'modified=' . $db->quote($now);
                $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_SITES))->set($set)->where('id=' . (int) $site->id))->execute();
                $site = self::site((int) $site->id);
            }
            if ($get('cms_ver') !== '') {
                self::setCore((int) $site->id, (string) $site->cms, $get('cms_ver'));
            }
            if ($get('item') !== '') {
                // An empty version never erases a known one.
                if ($get('version') !== '' || !self::hasItem((int) $site->id, $get('item'))) {
                    self::setItem((int) $site->id, $get('item'), $get('version'));
                }
                $r['items']++;
            }
        }
        return $r;
    }

    /** Client with an active service whose domain / label is this domain (with or without www). */
    public static function clientForDomain(string $domain): int
    {
        // The host of the site (a site in a sub folder belongs to the client of its domain).
        $d = preg_replace('/^www\./', '', explode('/', self::domain($domain))[0]);
        if ($d === '') return 0;
        $db = self::db();
        $q = $db->getQuery(true)->select('s.client_id')->from($db->quoteName(Notify::T_SERVICES, 's'))
            ->join('INNER', $db->quoteName(Notify::T_CLIENTS, 'c') . ' ON c.id=s.client_id')
            ->where('LOWER(TRIM(s.label)) IN (' . $db->quote($d) . ',' . $db->quote('www.' . $d) . ',' . $db->quote('https://' . $d) . ',' . $db->quote('https://www.' . $d) . ')')
            ->order("(s.status='active') DESC, (c.status='active') DESC, s.id ASC");
        $id = (int) $db->setQuery($q, 0, 1)->loadResult();
        // A sub domain (edu-klinika.huanet.eu): the client of its main domain (huanet.eu).
        $parts = explode('.', $d);
        $keep = preg_match('/\.(com|net|org|gov|edu|co|ac)\.[a-z]{2}$/', $d) ? 3 : 2;
        if (!$id && count($parts) > $keep) {
            return self::clientForDomain(implode('.', array_slice($parts, -$keep)));
        }
        return $id;
    }

    /** Sites without a client get the client of their domain where one is found. Returns how many. */
    public static function autoAssign(): int
    {
        $db = self::db();
        $n = 0;
        foreach ($db->setQuery($db->getQuery(true)->select('id, domain')->from($db->quoteName(self::T_SITES))->where('client_id=0'))->loadObjectList() as $s) {
            if ($cid = self::clientForDomain((string) $s->domain)) {
                $db->setQuery($db->getQuery(true)->update($db->quoteName(self::T_SITES))->set('client_id=' . $cid)->where('id=' . (int) $s->id))->execute();
                $n++;
            }
        }
        return $n;
    }

    /** Rows of the Excel export / template: one row per extension of every site. */
    public static function exportRows(): array
    {
        $rows = [['Email', 'Πελάτης', 'Site', 'CMS', 'Έκδοση CMS', 'Extension', 'Έκδοση']];
        foreach (self::sites() as $s) {
            $client = Notify::clientLabel((object) ['name' => $s->client_name, 'company' => $s->client_company, 'email' => '']);
            $base = [(string) $s->client_email, $client, (string) $s->domain, self::CMS[$s->cms] ?? '', (string) $s->cms_version];
            $ext = array_values(array_filter(self::items((int) $s->id), static fn($i) => !(int) $i->is_core));
            if (!$ext) {
                $rows[] = array_merge($base, ['', '']);
            }
            foreach ($ext as $i) {
                $rows[] = array_merge($base, [(string) $i->name, (string) $i->version]);
            }
        }
        return $rows;
    }
}
