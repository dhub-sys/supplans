<?php
\defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Support\Component\Supportplans\Site\Helper\NotifyUi;
use Support\Component\Supportplans\Site\Helper\OfferHelper;
use Support\Component\Supportplans\Site\View\Notify\HtmlView;

echo \Support\Component\Supportplans\Site\Helper\Assets::css('supportplans.css', 'offers.css', 'notify.css');
$spItemid = OfferHelper::itemid();
$spParams = $this->params;
$spCompany = trim((string) $spParams->get('brand_name', '')) ?: Factory::getApplication()->get('sitename', 'Dashboard');
$spLogoUrl = OfferHelper::assetUrl((string) $spParams->get('brand_logo', ''));
$spInitials = '';
foreach (preg_split('/\s+/u', $spCompany, -1, PREG_SPLIT_NO_EMPTY) as $word) { $spInitials .= \Support\Component\Supportplans\Site\Helper\OfferHelper::upperGr(mb_substr($word, 0, 1)); if (mb_strlen($spInitials) >= 2) break; }
if ($spInitials === '') $spInitials = 'SP';
$e = [NotifyUi::class, 'e'];
$templates = [
    'overview' => 'overview', 'settings' => 'settings',
    'clients' => $this->mode === 'list' ? 'clients' : 'client',
    'services' => $this->mode === 'list' ? 'services' : 'service',
    'catalog' => $this->mode === 'list' ? 'catalog' : 'catalogitem',
    'reports' => $this->mode === 'list' ? 'reports' : 'report',
    'campaigns' => $this->mode === 'list' ? 'campaigns' : 'campaign',
    'log' => $this->selected ? 'message' : 'log',
    'invoices' => $this->mode === 'list' ? 'invoices' : 'invoice',
    'namedays' => 'namedays', 'greetsettings' => 'greetsettings',
    'sites' => $this->mode === 'list' ? 'sites' : 'site', 'siteupdates' => 'siteupdates', 'sitedigest' => 'sitedigest',
    'rounds' => $this->mode === 'list' ? 'rounds' : 'round', 'sitesettings' => 'sitesettings',
];
?>
<div class="sp-saas-root">
<header class="sp-appbar">
 <div class="sp-brand">
  <?php if ($spLogoUrl !== ''): ?><span class="sp-brandlogo sp-brandlogo-natural"><img src="<?php echo $e($spLogoUrl); ?>" alt="<?php echo $e($spCompany); ?>"></span><?php else: ?><span class="sp-brandmark"><?php echo $e($spInitials); ?></span><?php endif; ?>
  <div class="sp-brand-copy"><strong><?php echo $e($spCompany); ?></strong><small>Dashboard</small></div>
 </div>
 <div class="sp-app-actions"><span class="sp-header-pill"><span class="sp-header-dot"></span>Workspace</span></div>
</header>
<main class="sp-app"><div class="sp-wrap"><div class="sp-app-layout"><aside class="sp-sidebar">
  <?php echo \Support\Component\Supportplans\Site\Helper\Sidebar::head(); ?>
  <?php echo \Support\Component\Supportplans\Site\Helper\Sidebar::nav($this->section === 'invoices' ? 'invoices' : (isset(HtmlView::GREET_SECTIONS[$this->section]) ? 'greetings' : (isset(HtmlView::SITE_SECTIONS[$this->section]) ? 'maintenance' : ($this->section === 'clients' ? 'clients' : 'notify')))); ?>
  <?php echo \Support\Component\Supportplans\Site\Helper\Sidebar::bottom(); ?>
</aside>
<section class="sp-workspace sp-offers-workspace">
 <?php
 // Section switcher: one tidy drop-down (grouped) instead of a long row of tabs.
 if (isset(HtmlView::SITE_SECTIONS[$this->section])) {
     $spArea = 'Συντήρηση sites';
     $spGroups = ['' => HtmlView::SITE_SECTIONS];
 } elseif (isset(HtmlView::GREET_SECTIONS[$this->section])) {
     $spArea = 'Ευχές & Αποστολές';
     $spGroups = ['' => HtmlView::GREET_SECTIONS];
 } elseif ($this->section !== 'invoices') {
     $spArea = 'Πελάτες & ανανεώσεις';
     $spGroups = [
         '' => ['overview' => 'Επισκόπηση ανανεώσεων'],
         'Πελάτες & υπηρεσίες' => ['clients' => 'Πελάτες', 'services' => 'Υπηρεσίες πελατών', 'catalog' => 'Κατάλογος υπηρεσιών'],
         'Επικοινωνία' => ['reports' => 'Αναφορές maintenance', 'log' => 'Ιστορικό μηνυμάτων'],
         'Ρυθμίσεις' => ['settings' => 'Ρυθμίσεις email'],
     ];
 } else {
     $spGroups = [];
 }
 $spCurrent = '';
 foreach ($spGroups as $g) if (isset($g[$this->section])) $spCurrent = $g[$this->section];
 $spFailed = (int) ($this->counts['failed'] ?? 0);
 ?>
 <?php if ($spGroups): ?>
 <div class="sp-n-toolbar" id="sp-n-toolbar">
  <details class="sp-n-switch">
   <summary><span class="sp-n-switch-k"><?php echo $e($spArea); ?></span><strong><?php echo $e($spCurrent); ?></strong><?php if ($spFailed && isset($spGroups['Επικοινωνία'])): ?><span class="sp-offer-status is-rejected" title="Μηνύματα που απέτυχαν"><?php echo $spFailed; ?></span><?php endif; ?><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></summary>
   <div class="sp-n-switch-menu">
    <?php foreach ($spGroups as $gTitle => $gItems): ?>
    <div class="sp-n-switch-group"><?php if ($gTitle !== ''): ?><span><?php echo $e($gTitle); ?></span><?php endif; ?>
     <?php foreach ($gItems as $key => $label): ?><a class="<?php echo $this->section === $key ? 'is-active' : ''; ?>" href="<?php echo NotifyUi::url($key === 'overview' ? '' : 'section=' . $key); ?>"><?php echo $e($label); ?><?php if ($key === 'log' && $spFailed): ?> <span class="sp-offer-status is-rejected"><?php echo $spFailed; ?></span><?php endif; ?></a><?php endforeach; ?>
    </div>
    <?php endforeach; ?>
   </div>
  </details>
 </div>
 <?php endif; ?>
 <script>function spSubmit(task){var f=document.getElementById('adminForm');if(!f)return;if(!f.reportValidity||f.reportValidity()){f.querySelector('input[name="task"]').value=task;f.submit();}}</script>
 <script>window.spCustomVariables=function(){return <?php echo json_encode([['{greeting}','Προσφώνηση (π.χ. Αγαπητέ/ή πελάτη)'],['{client_name}','Όνομα πελάτη'],['{client_company}','Εταιρεία πελάτη'],['{service}','Υπηρεσία'],['{label}','Domain / περιγραφή'],['{expiry_date}','Ημ/νία λήξης'],['{expiry_phrase}','«λήγει σε 7 ημέρες»'],['{price}','Τιμή'],['{duration}','Διάρκεια'],['{period}','Περίοδος αναφοράς'],['{services_list}','Λίστα υπηρεσιών πελάτη']], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;};</script>
<?php echo $this->loadTemplate($templates[$this->section]); ?>
<script>(function(){var t=document.getElementById('sp-n-toolbar'),a=document.querySelector('.sp-workspace > .sp-standalone-actions');if(t&&a){a.classList.add('is-in-toolbar');t.appendChild(a);}
document.addEventListener('click',function(ev){document.querySelectorAll('details.sp-n-switch[open]').forEach(function(d){if(!d.contains(ev.target))d.open=false;});});
document.addEventListener('keydown',function(ev){if(ev.key==='Escape')document.querySelectorAll('details.sp-n-switch[open]').forEach(function(d){d.open=false;});});})();</script>
</section></div></div></main>
</div>
<?php echo \Support\Component\Supportplans\Site\Helper\Assets::js('offers-editor.js'); ?>
