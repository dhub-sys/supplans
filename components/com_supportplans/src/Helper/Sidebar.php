<?php
namespace Support\Component\Supportplans\Site\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Router\Route;

/** Side navigation of the Service Hub (used by the Client Management and activity log pages). */
final class Sidebar
{
    public const ICON_CLIENTS = '<svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M21.5 20a6.5 6.5 0 0 0-4.5-6.2"/></svg>';
    public const ICON_DOCUMENTS = '<svg viewBox="0 0 24 24"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M8 13h8M8 16h5"/></svg>';
    public const ICON_STRUCTURES = '<svg viewBox="0 0 24 24"><rect x="9" y="3" width="6" height="4" rx="1"/><rect x="3" y="16" width="6" height="4" rx="1"/><rect x="15" y="16" width="6" height="4" rx="1"/><path d="M12 7v4M6 16v-2.5a1.5 1.5 0 0 1 1.5-1.5h9a1.5 1.5 0 0 1 1.5 1.5V16"/></svg>';
    public const ICON_RENEWALS = '<svg viewBox="0 0 24 24"><path d="M20 11a8 8 0 0 0-14.3-4.9L4 8"/><path d="M4 3.5V8h4.5"/><path d="M4 13a8 8 0 0 0 14.3 4.9L20 16"/><path d="M20 20.5V16h-4.5"/><path d="M12 8.5v7M14.2 10.2c-.4-.7-1.2-1.1-2.2-1.1-1.3 0-2.2.7-2.2 1.6 0 2.2 4.6 1.2 4.6 3.4 0 .9-1 1.6-2.4 1.6-1.1 0-2-.4-2.4-1.2"/></svg>';
    public const ICON_ACTIVITY = '<svg viewBox="0 0 24 24"><path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v5h5"/><path d="M12 7v5l3 2"/></svg>';

    public static function nav(string $active): string
    {
        $itemid = OfferHelper::itemid();
        $icons = [
            'plans' => '<svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 8h10M7 12h4M7 16h6"/></svg>',
            'serviceplans' => '<svg viewBox="0 0 24 24"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v16H6.5A2.5 2.5 0 0 0 4 21.5z"/><path d="M4 5.5v16M8 7h8M8 11h6"/></svg>',
            'offers' => '<svg viewBox="0 0 24 24"><path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4"/><path d="M14.2 11.6a2.6 2.6 0 1 0 0 3.8M9.5 12.8h3.2M9.5 14.4h3.2"/></svg>',
            'settings' => '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.88l.06.06-2.83 2.83-.06-.06A1.7 1.7 0 0 0 15 19.4a1.7 1.7 0 0 0-1 .6 1.7 1.7 0 0 0-.4 1.1V21h-4v-.1A1.7 1.7 0 0 0 8.6 19.4a1.7 1.7 0 0 0-1.88.34l-.06.06-2.83-2.83.06-.06A1.7 1.7 0 0 0 4.6 15a1.7 1.7 0 0 0-.6-1 1.7 1.7 0 0 0-1.1-.4H3v-4h.1A1.7 1.7 0 0 0 4.6 8.6a1.7 1.7 0 0 0-.34-1.88l-.06-.06 2.83-2.83.06.06A1.7 1.7 0 0 0 9 4.6a1.7 1.7 0 0 0 1-.6 1.7 1.7 0 0 0 .4-1.1V3h4v.1A1.7 1.7 0 0 0 15.4 4.6a1.7 1.7 0 0 0 1.88-.34l.06-.06 2.83 2.83-.06.06A1.7 1.7 0 0 0 19.4 9c.1.4.3.75.6 1 .3.25.7.4 1.1.4h.1v4h-.1c-.4 0-.8.15-1.1.4-.3.25-.5.6-.6 1z"/></svg>',
            'help' => '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M9.8 9a2.3 2.3 0 1 1 3.7 1.8c-.9.6-1.5 1-1.5 2.2"/><path d="M12 17h.01"/></svg>',
        ];
        // Πλάνα, then Έγγραφα with its document types as a sub menu, then the rest.
        // Επισκόπηση, Έγγραφα (Πακέτα — with the plans as a tab —, Προσφορές, Προτάσεις δομής),
        // Ανανεώσεις, Ρυθμίσεις, Ιστορικό, Documentation, Changelog.
        $items = [
            'overview' => ['Επισκόπηση', '<svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>'],
            'clients' => ['Πελάτες', self::ICON_CLIENTS],
            'documents' => ['Όλα τα έγγραφα', self::ICON_DOCUMENTS],
            'plans' => ['Πακέτα', $icons['plans']],
            'offers' => ['Προσφορές', $icons['offers']],
            'structures' => ['Προτάσεις δομής', self::ICON_STRUCTURES],
            'notify' => ['Ανανεώσεις', self::ICON_RENEWALS],
            'invoices' => ['Υπενθυμίσεις πληρωμών', '<svg viewBox="0 0 24 24"><path d="M6 3h9l4 4v14l-2.5-1.5L14 21l-2.5-1.5L9 21l-2.5-1.5L4 21V5a2 2 0 0 1 2-2z"/><path d="M8 9h6M8 13h8"/><circle cx="17.5" cy="5.5" r="3" fill="currentColor" stroke="none"/></svg>'],
            'maintenance' => ['Συντήρηση sites', '<svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="13" rx="2"/><path d="M8 21h8M12 17v4"/><path d="M14.5 8.5l-3.5 3.5-1.5-1.5"/></svg>'],
            'greetings' => ['Ευχές & Αποστολές', '<svg viewBox="0 0 24 24"><rect x="3" y="9" width="18" height="12" rx="2"/><path d="M12 9v12M3 13h18"/><path d="M12 9c-1.5-3.5-5.5-4-6-1.5S9 9 12 9zM12 9c1.5-3.5 5.5-4 6-1.5S15 9 12 9z"/></svg>'],
            'settings' => ['Ρυθμίσεις', $icons['settings']],
            'activity' => ['Ιστορικό ενεργειών', self::ICON_ACTIVITY],
            'help' => ['Documentation', $icons['help']],
            'changelog' => ['Changelog', '<svg viewBox="0 0 24 24"><path d="M12 8v4l3 2"/><circle cx="12" cy="12" r="9"/><path d="M7 3.5 5 2M17 3.5 19 2"/></svg>'],
        ];
        $items['sites'] = $items['maintenance'];
        $items['comms'] = $items['greetings'];
        $items['system'] = $items['help'];
        // Where each entry leads.
        $url = static fn(string $q): string => Route::_('index.php?option=com_supportplans&' . $q . '&tmpl=component&spapp=1&Itemid=' . $itemid);
        $n = static fn(string $section): string => 'view=notify&section=' . $section;
        // Sections with their sub menus (v1.39.3): only the section of the current page is open.
        $menu = [
            'overview' => ['view=overview'],
            'clients' => [$n('clients')],
            'notify' => ['Ανανεώσεις & πληρωμές', [
                'notify:overview' => ['Επισκόπηση ανανεώσεων', $n('overview')],
                'notify:services' => ['Υπηρεσίες πελατών', $n('services')],
                'invoices' => ['Υπενθυμίσεις πληρωμών', $n('invoices')],
                'notify:catalog' => ['Κατάλογος υπηρεσιών', $n('catalog')],
            ]],
            'documents' => ['Έγγραφα', [
                'documents' => ['Όλα τα έγγραφα', 'view=documents'],
                'plans' => ['Πακέτα', 'view=documents&type=plan'],
                'offers' => ['Προσφορές', 'view=documents&type=offer'],
                'structures' => ['Προτάσεις δομής', 'view=documents&type=structure'],
            ]],
            'sites' => ['Συντήρηση sites', [
                'notify:sites' => ['Sites', $n('sites')],
                'notify:siteupdates' => ['Νέες ενημερώσεις', $n('siteupdates')],
                'notify:sitedigest' => ['Σύνοψη πελατών', $n('sitedigest')],
                'notify:rounds' => ['Ιστορικό ενημερώσεων', $n('rounds')],
                'notify:reports' => ['Αναφορές maintenance', $n('reports')],
            ]],
            'comms' => ['Επικοινωνία', [
                'notify:campaigns' => ['Αποστολές & ευχές', $n('campaigns')],
                'notify:namedays' => ['Ονομαστικές εορτές', $n('namedays')],
                'notify:log' => ['Ιστορικό email', $n('log')],
            ]],
            'settings' => ['Ρυθμίσεις', [
                'settings' => ['Γενικές ρυθμίσεις', 'view=settings'],
                'notify:settings' => ['Email & πρότυπα', $n('settings')],
                'notify:greetsettings' => ['Ευχές', $n('greetsettings')],
                'notify:sitesettings' => ['Συντήρηση sites', $n('sitesettings')],
            ]],
            'system' => ['Σύστημα & βοήθεια', [
                'activity' => ['Ιστορικό ενεργειών', 'view=activity'],
                'help' => ['Documentation', 'view=help'],
                'changelog' => ['Changelog', 'view=help&section=changelog'],
            ]],
        ];
        // The plans page belongs to Πακέτα; old keys of the notify view.
        $active = ['serviceplans' => 'plans', 'clients' => 'clients', 'notify' => 'notify:overview', 'greetings' => 'notify:campaigns', 'maintenance' => 'notify:sites'][$active] ?? $active;
        if ($active === 'notify:clients') $active = 'clients';
        if ($active === 'notify:invoices') $active = 'invoices';
        $e = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $html = '<nav class="sp-side-nav sp-nav-tree">';
        foreach ($menu as $key => $entry) {
            [$label, $icon] = $items[$key];
            if (!is_array($entry[1] ?? null)) {
                $html .= '<a class="sp-side-link' . ($key === $active ? ' is-active' : '') . '" href="' . $e($url($entry[0])) . '"><span class="sp-side-icon">' . $icon . '</span><span>' . $e($label) . '</span></a>';
                continue;
            }
            [$title, $subs] = $entry;
            $open = isset($subs[$active]);
            $first = reset($subs)[1];
            $html .= '<div class="sp-nav-grp' . ($open ? ' is-open is-current' : '') . '" data-grp="' . $e($key) . '">'
                . '<a class="sp-side-link sp-nav-parent' . ($open ? ' is-parent-active' : '') . '" href="' . $e($url($first)) . '" aria-expanded="' . ($open ? 'true' : 'false') . '">'
                . '<span class="sp-side-icon">' . $icon . '</span><span>' . $e($title) . '<i class="sp-nav-chev" aria-hidden="true"></i></span></a>'
                . '<div class="sp-nav-sub">';
            foreach ($subs as $k => [$sl, $q]) {
                $html .= '<a class="sp-side-link is-sub' . ($k === $active ? ' is-active' : '') . '" href="' . $e($url($q)) . '"><span>' . $e($sl) . '</span></a>';
            }
            $html .= '</div></div>';
        }
        // A click on a section opens it (and closes the others); with the sidebar as icons only it leads to its first page.
        $html .= '<script>(function(){var nav=document.currentScript.parentNode;nav.querySelectorAll(".sp-nav-parent").forEach(function(a){a.addEventListener("click",function(ev){'
            . 'var sb=nav.closest(".sp-sidebar");if(document.documentElement.classList.contains("sp-sb-collapsed")||(sb&&sb.getBoundingClientRect().width<140)||window.innerWidth<=900)return;'
            . 'ev.preventDefault();var g=a.parentNode,open=!g.classList.contains("is-open");'
            . 'nav.querySelectorAll(".sp-nav-grp.is-open").forEach(function(o){if(o!==g){o.classList.remove("is-open");o.firstChild.setAttribute("aria-expanded","false");}});'
            . 'g.classList.toggle("is-open",open);a.setAttribute("aria-expanded",open?"true":"false");});});})();</script>';
        return $html . '</nav>';
    }

    /**
     * Logo of the sidebar: the "Λογότυπο sidebar" setting (as is, or white when chosen), else the
     * business logo in white, because the sidebar is dark. ['url' => …, 'white' => bool]
     */
    public static function logo(): array
    {
        $params = \Joomla\CMS\Component\ComponentHelper::getParams('com_supportplans');
        $own = trim((string) $params->get('sidebar_logo', ''));
        if ($own !== '') {
            return ['url' => OfferHelper::assetUrl($own), 'white' => (bool) (int) $params->get('sidebar_logo_white', 0)];
        }
        return ['url' => OfferHelper::brand()['logo'], 'white' => true];
    }

    /**
     * Top of the sidebar: section label and the burger button that collapses the sidebar to its
     * icons. The state is kept per browser (localStorage) and applied before the page is painted,
     * so the sidebar does not jump on every page load.
     */
    public static function head(): string
    {
        // The logo moves from the white top bar into the top of the sidebar (wide screens).
        $brand = OfferHelper::brand();
        $l = self::logo();
        $logo = $l['url'] !== ''
            ? '<img src="' . htmlspecialchars($l['url'], ENT_QUOTES, 'UTF-8') . '" alt="' . htmlspecialchars($brand['name'], ENT_QUOTES, 'UTF-8') . '"' . ($l['white'] ? ' class="is-white"' : '') . '>'
            : '<strong>' . htmlspecialchars($brand['name'], ENT_QUOTES, 'UTF-8') . '</strong>';
        return '<script>(function(){var r=document.documentElement;r.classList.add("sp-sb-layout");try{if(localStorage.getItem("spSidebar")==="collapsed")r.classList.add("sp-sb-collapsed");}catch(e){}})();</script>'
            . '<div class="sp-sb-head"><span class="sp-sb-brand">' . $logo . '</span>'
            . '<button type="button" class="sp-sb-toggle" aria-label="Σύμπτυξη μενού" title="Σύμπτυξη / ανάπτυξη μενού" aria-expanded="true"><span></span><span></span><span></span></button></div>'
            . Year::banner()
            . '<script>(function(){'
            . 'var root=document.documentElement,btn=document.currentScript.parentNode.querySelector(".sp-sb-toggle");'
            . 'function sync(){var c=root.classList.contains("sp-sb-collapsed");btn.setAttribute("aria-expanded",c?"false":"true");btn.setAttribute("aria-label",c?"Ανάπτυξη μενού":"Σύμπτυξη μενού");}'
            // Labels as tooltips of the icons when the sidebar is collapsed.
            . 'function titles(){document.querySelectorAll(".sp-sidebar .sp-side-link,.sp-sidebar .sp-side-joomla").forEach(function(a){if(!a.title){var t=a.classList.contains("sp-side-link")?a.querySelector("span:last-child"):a;if(t)a.title=t.textContent.replace(/[↪]/g,"").trim();}});}'
            . 'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",titles);else titles();'
            . 'btn.addEventListener("click",function(){root.classList.add("sp-sb-anim");var c=root.classList.toggle("sp-sb-collapsed");try{localStorage.setItem("spSidebar",c?"collapsed":"expanded");}catch(e){}sync();});'
            . 'sync();})();</script>';
    }

    /** Links added to the older templates, which keep their own static navigation. */
    public static function extraLink(string $view, bool $active = false): string
    {
        $itemid = OfferHelper::itemid();
        [$label, $icon] = [
            'activity' => ['Ιστορικό ενεργειών', self::ICON_ACTIVITY],
            'structures' => ['Προτάσεις δομής', self::ICON_STRUCTURES],
            'documents' => ['Έγγραφα', self::ICON_DOCUMENTS],
        ][$view] ?? ['Ανανεώσεις', self::ICON_RENEWALS];
        return '<a class="sp-side-link' . ($active ? ' is-active' : '') . '" href="' . Route::_('index.php?option=com_supportplans&view=' . $view . '&tmpl=component&spapp=1&Itemid=' . $itemid) . '"><span class="sp-side-icon">' . $icon . '</span><span>' . $label . '</span></a>';
    }

    /**
     * Bottom of the sidebar: the signed-in user (round photo, else initials) and "Αποσύνδεση"
     * with an exit icon. The photo is set in Ρυθμίσεις → Ο λογαριασμός μου.
     */
    public static function bottom(): string
    {
        $app = \Joomla\CMS\Factory::getApplication();
        $uid = (int) $app->getSession()->get('supportplans.auth.user_id', 0);
        $user = $uid ? \Joomla\CMS\Factory::getContainer()->get(\Joomla\CMS\User\UserFactoryInterface::class)->loadUserById($uid) : null;
        $name = trim((string) ($user->name ?? '')) ?: (string) ($user->username ?? '');
        $e = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $photo = self::avatar($uid);
        $initials = '';
        foreach (preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY) as $w) {
            $initials .= OfferHelper::upperGr(mb_substr($w, 0, 1));
            if (mb_strlen($initials) >= 2) break;
        }
        $itemid = OfferHelper::itemid();
        $logout = rtrim(\Joomla\CMS\Uri\Uri::root(), '/') . '/index.php?option=com_supportplans&task=auth.logout&tmpl=component&Itemid=' . $itemid;
        return '<div class="sp-sidebar-bottom sp-sb-user">'
            . '<a class="sp-user" href="' . $e(OfferHelper::url('view=settings', false)) . '#sp-my-account" title="Ο λογαριασμός μου">'
            . '<span class="sp-user-photo">' . ($photo !== '' ? '<img src="' . $e($photo) . '" alt="">' : $e($initials ?: '?')) . '</span>'
            . '<span class="sp-user-text"><strong>' . $e($name) . '</strong><small>' . $e((string) ($user->email ?? '')) . '</small></span></a>'
            . '<a class="sp-side-joomla sp-logout" href="' . $e($logout) . '" title="Αποσύνδεση"><span class="sp-logout-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 20H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h4"/><path d="M16 16l4-4-4-4"/><path d="M20 12H9"/></svg></span><span>Αποσύνδεση</span></a>'
            . '</div>';
    }

    /** URL of the user's photo ('' when none). */
    public static function avatar(int $uid): string
    {
        $path = trim((string) \Joomla\CMS\Component\ComponentHelper::getParams('com_supportplans')->get('avatar_' . $uid, ''));
        return $path !== '' ? OfferHelper::assetUrl($path) : '';
    }
}
