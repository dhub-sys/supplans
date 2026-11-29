<?php
\defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
use Support\Component\Supportplans\Site\Helper\Notify;
use Support\Component\Supportplans\Site\Helper\NotifyUi;
use Support\Component\Supportplans\Site\Helper\OfferHelper;

$e = [NotifyUi::class, 'e'];
$c = $this->selected;
$v = static fn($k, $d = '') => $c ? $c->$k : $d;
$activeCount = $c ? count(array_filter($this->services, static fn($s) => $s->status === 'active')) : 0;
?>
<div class="sp-standalone-actions sp-offer-actions">
 <button type="button" class="btn btn-primary" onclick="spSubmit('notify.saveClient')">Αποθήκευση</button>
 <a class="btn btn-outline-secondary" href="<?php echo NotifyUi::url('section=clients'); ?>">Κλείσιμο</a>
 <?php if ($c): ?><a class="btn btn-outline-primary" href="<?php echo NotifyUi::url('section=services&mode=new&client_id=' . (int) $c->id); ?>">＋ Ανάθεση υπηρεσίας</a><?php endif; ?>
 <?php if ($c && $activeCount === 0): ?><?php echo NotifyUi::button('deleteClient', ['id' => $c->id], 'Διαγραφή πελάτη', 'Οριστική διαγραφή του πελάτη και όλων των δεδομένων του;', 'btn btn-outline-danger'); ?><?php endif; ?>
</div>
<?php if ($c): $st = $this->clientStats; $docs = $this->clientDocs; $byType = array_count_values(array_column($docs, 'type'));
  $clientSites = \Support\Component\Supportplans\Site\Helper\Sites::sites('', '', (int) $c->id); ?>
<section class="sp-cc-head">
 <div class="sp-cc-id">
  <span class="sp-eyebrow">Καρτέλα πελάτη</span>
  <h1><?php echo $e(trim((string) $c->name) !== '' ? $c->name : Notify::clientLabel($c)); ?></h1>
  <div class="sp-cc-meta">
   <?php if (trim((string) $c->company) !== '' && trim((string) $c->name) !== ''): ?><span><?php echo $e($c->company); ?></span><?php endif; ?>
   <a href="mailto:<?php echo $e($c->email); ?>"><?php echo $e($c->email); ?></a>
   <?php if ($st['first'] !== ''): ?><span>Πελάτης από <?php echo $e(Notify::dateGr($st['first'])); ?></span><?php endif; ?>
   <?php echo $c->status === 'active' ? '<span class="sp-offer-status is-accepted">Ενεργός</span>' : '<span class="sp-offer-status is-rejected">Ανενεργός</span>'; ?>
   <?php if ($c->unsubscribed_at): ?><span class="sp-offer-status">Εκτός ενημερώσεων</span><?php endif; ?>
  </div>
 </div>
 <div class="sp-cc-kpis">
  <a href="#sp-c-services" data-go="services"><span>Ενεργές υπηρεσίες</span><strong><?php echo (int) $st['active']; ?></strong><small><?php echo $e(Notify::money($st['yearly'])); ?> / έτος + ΦΠΑ<?php echo $st['paused'] ? ' · ' . (int) $st['paused'] . ' σε παύση' : ''; ?></small></a>
  <a href="#sp-n-payments" data-go="payments"><span>Συνολικές πληρωμές</span><strong><?php echo $e(Notify::money($st['paid'] + $st['invoices_paid'])); ?></strong><small>με ΦΠΑ<?php echo $st['invoices_open'] > 0 ? ' · ανοιχτά ' . $e(Notify::money($st['invoices_open'])) : ''; ?></small></a>
  <a href="#sp-n-payments" data-go="payments"><span>Ανανεώσεις</span><strong><?php echo (int) $st['renewals']; ?></strong><small><?php echo $st['complimentary'] ? (int) $st['complimentary'] . ' παραχωρήσεις' : 'πληρωμένες'; ?></small></a>
  <a href="#sp-c-docs" data-go="docs"><span>Πακέτα / Προσφορές</span><strong><?php echo (int) ($byType['plan'] ?? 0); ?> / <?php echo (int) ($byType['offer'] ?? 0); ?></strong><small><?php echo (int) ($byType['structure'] ?? 0); ?> προτάσεις δομής</small></a>
  <a href="#sp-c-sites" data-go="sites"><span>Sites</span><strong><?php echo count($clientSites); ?></strong><small>συντήρηση</small></a>
 </div>
 <?php $tabCount = static fn($n) => $n ? ' <i>' . (int) $n . '</i>' : ''; ?>
 <nav class="sp-cc-tabs" role="tablist" aria-label="Καρτέλα πελάτη">
  <button type="button" data-go="services" role="tab">Υπηρεσίες<?php echo $tabCount($st['active'] + $st['paused']); ?></button>
  <button type="button" data-go="docs" role="tab">Έγγραφα<?php echo $tabCount(count($docs)); ?></button>
  <button type="button" data-go="payments" role="tab">Πληρωμές<?php echo $tabCount($st['renewals'] + $st['complimentary'] + $st['invoices']); ?></button>
  <button type="button" data-go="sites" role="tab">Sites<?php echo $tabCount(count($clientSites)); ?></button>
  <button type="button" data-go="reminders" role="tab">Υπενθυμίσεις<?php echo $tabCount(count($this->groups)); ?></button>
  <button type="button" data-go="messages" role="tab">Μηνύματα</button>
  <button type="button" data-go="details" role="tab">Στοιχεία</button>
 </nav>
</section>
<?php endif; ?>
<form action="<?php echo $e(OfferHelper::url('task=notify.saveClient', false)); ?>" method="post" id="adminForm">
 <div class="sp-card" data-tab="details" id="sp-c-details">
  <h2><?php echo $c ? 'Στοιχεία πελάτη' : 'Νέος πελάτης'; ?></h2>
  <div class="sp-grid">
   <label>Ονοματεπώνυμο<input name="name" value="<?php echo $e($v('name')); ?>"></label>
   <label>Εταιρεία<input name="company" value="<?php echo $e($v('company')); ?>"></label>
   <label>Email *<input type="email" name="email" required value="<?php echo $e($v('email')); ?>"></label>
   <label>Κατάσταση<?php echo NotifyUi::select('status', Notify::CLIENT_STATUSES, $v('status', 'active')); ?></label>
   <div class="sp-wide sp-check-row"><label class="sp-check"><input type="checkbox" name="lang_en" value="1"<?php echo $v('lang') === 'en' ? ' checked' : ''; ?>> 🇬🇧 Επικοινωνία στα αγγλικά</label><small class="sp-n-help">Οι υπενθυμίσεις ανανέωσης και πληρωμής, οι αναφορές, οι ενημερώσεις sites και οι ευχές στέλνονται στα αγγλικά (τα αγγλικά κείμενα ορίζονται στις ρυθμίσεις, στις ενότητες «English»). Στις αποστολές (καμπάνιες) στέλνεται το αγγλικό κείμενο, αν έχει συμπληρωθεί. Γράψτε και την προσφώνηση στα αγγλικά, π.χ. Dear Mr Smith.</small></div>
   <label class="sp-wide">Προσφώνηση στα email<input name="salutation" maxlength="190" value="<?php echo $e($v('salutation')); ?>" placeholder="<?php echo $e(Notify::setting('notify_greeting')); ?> — π.χ. Αγαπητέ κύριε Δημητρίου"><small class="sp-n-help">Χωρίς κόμμα. Αν μείνει κενό, χρησιμοποιείται η γενική προσφώνηση των ρυθμίσεων email.</small></label>
   <?php $nd = (string) $v('nameday'); $ndMov = isset(Notify::MOVABLE_NAMEDAYS[$nd]) ? $nd : ''; [$ndM, $ndD] = preg_match('/^(\d{2})-(\d{2})$/', $nd, $ndm) ? [(int) $ndm[1], (int) $ndm[2]] : [0, 0]; ?>
   <div class="sp-wide sp-field sp-n-nameday">
    <span class="sp-field-label">Ονομαστική εορτή</span>
    <div class="sp-n-when">
     <select name="nd_day" aria-label="Ημέρα"><option value="0">Ημέρα</option><?php for ($i = 1; $i <= 31; $i++): ?><option value="<?php echo $i; ?>"<?php echo $ndD === $i ? ' selected' : ''; ?>><?php echo $i; ?></option><?php endfor; ?></select>
     <select name="nd_month" aria-label="Μήνας"><option value="0">Μήνας</option><?php foreach (Notify::MONTHS_GEN as $i => $mn): ?><option value="<?php echo $i; ?>"<?php echo $ndM === $i ? ' selected' : ''; ?>><?php echo $e($mn); ?></option><?php endforeach; ?></select>
     <span class="sp-n-or">ή κινητή εορτή</span>
     <select name="nd_movable"><option value="">—</option><?php foreach (Notify::MOVABLE_NAMEDAYS as $key => [$label]): ?><option value="<?php echo $e($key); ?>"<?php echo $ndMov === $key ? ' selected' : ''; ?>><?php echo $e($label); ?></option><?php endforeach; ?></select>
    </div>
    <small class="sp-n-help"><?php if ($nd !== ''): ?>Φέτος: <b><?php echo $e(Notify::dateGr(Notify::namedayDate($nd, (int) date('Y')))); ?></b>. <?php endif; ?>Την ημέρα της γιορτής στέλνεται αυτόματα το μήνυμα ευχών (Ευχές &amp; Αποστολές → Ρυθμίσεις ευχών), στην ώρα αποστολής. Αφήστε κενό για να μη σταλεί. Οι κινητές εορτές υπολογίζονται από το Πάσχα κάθε χρονιάς.</small>
   </div>
   <label class="sp-wide">Σημειώσεις<textarea name="notes" rows="3"><?php echo $e($v('notes')); ?></textarea></label>
  </div>
  <p class="sp-foot">Σε ανενεργούς πελάτες δεν αποστέλλεται κανένα μήνυμα.</p>
 </div>
 <input type="hidden" name="id" value="<?php echo (int) ($c->id ?? 0); ?>"><input type="hidden" name="task" value="notify.saveClient">
 <?php echo HTMLHelper::_('form.token'); ?>
</form>
<?php if ($c): ?>
<div class="sp-card" data-tab="messages">
  <h2>Ενημερωτικά μηνύματα</h2>
  <p><?php if ($c->unsubscribed_at): ?>
    <span class="sp-offer-status">Διαγράφηκε στις <?php echo $e(Notify::datetimeGr($c->unsubscribed_at)); ?></span>
    <?php echo NotifyUi::button('unsubscribe', ['id' => $c->id, 'value' => 0], 'Επανεγγραφή', 'Επανεγγραφή μόνο αν ο πελάτης το ζήτησε. Συνέχεια;', 'btn btn-sm btn-outline-secondary'); ?>
  <?php else: ?>
    <span class="sp-offer-status is-accepted">Λαμβάνει</span>
    <?php echo NotifyUi::button('unsubscribe', ['id' => $c->id, 'value' => 1], 'Διαγραφή από ενημερώσεις', '', 'btn btn-sm btn-outline-secondary'); ?>
  <?php endif; ?></p>
  <p class="sp-n-help">Οι υπενθυμίσεις ανανέωσης και οι αναφορές maintenance αφορούν υπηρεσίες του πελάτη και στέλνονται πάντα· η διαγραφή ισχύει μόνο για τις «Αποστολές».</p>
</div>
<div class="sp-card" data-tab="services" id="sp-c-services">
  <div class="sp-title-row"><h2>Υπηρεσίες</h2><a class="btn btn-sm btn-outline-primary" href="<?php echo NotifyUi::url('section=services&mode=new&client_id=' . (int) $c->id); ?>">＋ Ανάθεση υπηρεσίας</a></div>
  <?php echo $this->loadTemplate('servicestable'); ?>
  <p class="sp-n-help">Οι υπηρεσίες σε <b>παύση</b> δεν λαμβάνουν υπενθυμίσεις και δεν μετρούν στα σύνολα. Με «Ενέργειες → Επανεκκίνηση» ορίζετε τη νέα ημερομηνία λήξης.</p>
  <?php if ($this->endedServices): ?>
  <details class="sp-cc-ended"><summary>Υπηρεσίες που διακόπηκαν (<?php echo count($this->endedServices); ?>)</summary>
   <div class="table-responsive"><table class="table sp-offer-table"><thead><tr><th>Υπηρεσία</th><th>Τελευταία λήξη</th><th>Σημειώσεις</th><th></th></tr></thead><tbody>
   <?php foreach ($this->endedServices as $x): ?><tr><td><a href="<?php echo NotifyUi::url('section=services&id=' . (int) $x->id); ?>"><?php echo $e(Notify::serviceFull($x)); ?></a></td><td><?php echo $e(Notify::dateGr($x->expiry_date)); ?></td><td><small class="text-muted"><?php echo nl2br($e((string) $x->notes)); ?></small></td>
    <td class="sp-num"><?php echo NotifyUi::button('endService', ['id' => $x->id, 'mode' => 'delete', 'back' => 'section=clients&id=' . (int) $c->id], 'Οριστική διαγραφή', 'Οριστική διαγραφή της υπηρεσίας και του ιστορικού πληρωμών της;', 'btn btn-sm btn-outline-danger'); ?></td></tr><?php endforeach; ?>
   </tbody></table></div>
  </details>
  <?php endif; ?>
</div>
<div class="sp-card" data-tab="docs" id="sp-c-docs">
  <div class="sp-title-row"><h2>Έγγραφα</h2><div class="sp-n-actions">
   <a class="btn btn-sm btn-outline-primary" href="<?php echo $e(OfferHelper::url('view=offers&mode=new', true)); ?>">＋ Προσφορά</a>
   <a class="btn btn-sm btn-outline-secondary" href="<?php echo $e(OfferHelper::url('view=documents', true)); ?>">Όλα τα έγγραφα</a></div></div>
  <?php if (!$this->clientDocs): ?><p class="text-muted">Δεν βρέθηκαν πακέτα, προσφορές ή προτάσεις δομής για αυτόν τον πελάτη.</p><?php else: ?>
  <div class="table-responsive"><table class="table sp-offer-table">
   <thead><tr><th>Α/Α</th><th>Είδος</th><th>Ημερομηνία</th><th>Project / Περιγραφή</th><th>Κατάσταση</th><th></th></tr></thead>
   <tbody><?php foreach ($this->clientDocs as $d): ?><tr>
    <td><strong><?php echo $e($d['number']); ?></strong></td>
    <td><span class="sp-doc-type is-<?php echo $e($d['type']); ?>"><?php echo $e(\Support\Component\Supportplans\Site\Helper\Documents::TYPES[$d['type']]); ?></span></td>
    <td><?php echo $e(Notify::dateGr(substr((string) $d['date'], 0, 10))); ?></td>
    <td><?php echo $e($d['title'] ?: '—'); ?><?php if ($d['auto']): ?><br><small class="text-muted" title="Βρέθηκε από το όνομα πελάτη του εγγράφου">αυτόματα από το όνομα «<?php echo $e($d['customer']); ?>»</small><?php endif; ?></td>
    <td><?php echo $e($d['statusLabel']); ?></td>
    <td class="sp-num sp-row-actions"><a class="sp-doc-btn" href="<?php echo $e(OfferHelper::url($d['open'], true)); ?>">Άνοιγμα</a><a class="sp-doc-btn" href="<?php echo $e(OfferHelper::url($d['pdf'], true)); ?>" target="_blank" rel="noopener">Pdf</a>
     <?php if ($d['auto']): ?><?php echo NotifyUi::button('linkDoc', ['type' => $d['type'], 'doc' => $d['id'], 'client_id' => $c->id], 'Σύνδεση', '', 'sp-doc-btn'); ?><?php else: ?><?php echo NotifyUi::button('linkDoc', ['type' => $d['type'], 'doc' => $d['id'], 'client_id' => 0, 'back_client' => $c->id], 'Αποσύνδεση', 'Αποσύνδεση του εγγράφου από τον πελάτη;', 'sp-doc-btn'); ?><?php endif; ?></td>
   </tr><?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
  <?php $mine = array_map(static fn($x) => $x['type'] . ':' . $x['id'], $this->clientDocs);
  $others = array_values(array_filter(\Support\Component\Supportplans\Site\Helper\Documents::all(), static fn($d) => !(int) $d['client_id'] && !in_array($d['type'] . ':' . $d['id'], $mine, true))); ?>
  <?php if ($others): ?>
  <form method="post" action="<?php echo $e(OfferHelper::url('task=notify.linkDoc', false)); ?>" class="sp-n-filters sp-cc-link">
   <span class="sp-n-help">Σύνδεση εγγράφου με άλλο όνομα πελάτη:</span>
   <select name="doc_key" required><option value="">— Επιλέξτε έγγραφο —</option><?php foreach ($others as $d): ?><option value="<?php echo $e($d['type'] . ':' . $d['id']); ?>"><?php echo $e(\Support\Component\Supportplans\Site\Helper\Documents::TYPES[$d['type']] . ' ' . $d['number'] . ' · ' . $d['customer'] . ($d['title'] !== '' ? ' · ' . $d['title'] : '')); ?></option><?php endforeach; ?></select>
   <input type="hidden" name="client_id" value="<?php echo (int) $c->id; ?>"><?php echo HTMLHelper::_('form.token'); ?><button class="btn btn-sm btn-outline-primary">Σύνδεση</button>
  </form>
  <?php endif; ?>
</div>
<div class="sp-card" data-tab="sites" id="sp-c-sites">
  <div class="sp-title-row"><h2>Sites</h2><a class="btn btn-sm btn-outline-primary" href="<?php echo NotifyUi::url('section=sites&mode=new&client_id=' . (int) $c->id); ?>">＋ Νέο site</a></div>
  <?php if (!$clientSites): ?><p class="text-muted">Δεν έχει καταχωριστεί site για αυτόν τον πελάτη (Συντήρηση sites).</p><?php else: ?>
  <div class="table-responsive"><table class="table sp-offer-table"><thead><tr><th>Site</th><th>CMS</th><th class="sp-center">Extensions</th><th>Τελευταία ενημέρωση</th></tr></thead><tbody>
  <?php foreach ($clientSites as $cs): ?><tr><td><a href="<?php echo NotifyUi::url('section=sites&id=' . (int) $cs->id); ?>"><strong><?php echo $e($cs->domain); ?></strong></a></td><td><?php echo $e((\Support\Component\Supportplans\Site\Helper\Sites::CMS[$cs->cms] ?? '') . ' ' . $cs->cms_version); ?></td><td class="sp-center"><?php echo (int) $cs->items; ?></td><td><?php echo $cs->last_update ? $e(Notify::datetimeGr($cs->last_update)) : '—'; ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</div>
<div class="sp-card" data-tab="reminders" id="sp-c-reminders">
  <h2>Υπενθυμίσεις ανανέωσης</h2>
  <p class="sp-n-help">Οι υπηρεσίες με λήξεις σε απόσταση έως <?php echo (int) Notify::setting('notify_group_days'); ?> ημερών μεταξύ τους στέλνονται μαζί, σε ένα μήνυμα. Όταν ο πελάτης πληρώσει, πατήστε «Πληρώθηκε»: η λήξη μετακινείται και οι υπενθυμίσεις σταματούν. Για ημερομηνία πληρωμής, ποσό ή διαφορετική νέα λήξη, ανοίξτε την υπηρεσία.</p>
  <?php if (!$this->groups): ?><p class="text-muted">Δεν υπάρχουν υπηρεσίες με αυτόματες υπενθυμίσεις στο επόμενο διάστημα.</p><?php endif; ?>
  <?php foreach ($this->groups as $i => $g): ?><?php $next = Notify::nextReminderDate($g); ?>
  <div class="sp-n-group">
    <div><strong><?php echo count($g) > 1 ? 'Συνδυαστική υπενθύμιση' : 'Υπενθύμιση'; ?></strong> · επόμενη αποστολή: <strong><?php echo $e($next === null ? 'καμία' : (($next === Notify::today() ? 'σήμερα' : Notify::dateGr($next)) . (Notify::sendTimeLabel() !== '' ? ' ' . Notify::sendTimeLabel() : ''))); ?></strong>
      <ul><?php foreach ($g as $x): ?><li><?php echo $e(Notify::serviceFull($x)); ?> — <?php echo NotifyUi::expiry($x->expiry_date, $x->status); ?></li><?php endforeach; ?></ul></div>
    <div class="sp-row-actions"><a class="btn btn-sm btn-outline-primary" href="<?php echo NotifyUi::url('section=clients&id=' . (int) $c->id . '&preview=' . ($i + 1)); ?>#sp-n-preview">Προεπισκόπηση</a>
      <?php echo NotifyUi::button('remindNow', ['id' => $g[0]->id, 'back' => 'section=clients&id=' . (int) $c->id], 'Αποστολή τώρα', 'Αποστολή της υπενθύμισης στο ' . $c->email . ' τώρα;', 'btn btn-sm btn-outline-secondary'); ?>
      <form class="sp-inline-form" method="post" action="<?php echo $e(OfferHelper::url('task=notify.renewGroup', false)); ?>" onsubmit="return confirm(<?php echo $e(json_encode('Καταχώρηση πληρωμής για ' . (count($g) > 1 ? 'όλες τις ' . count($g) . ' υπηρεσίες' : 'την υπηρεσία') . '; Κάθε μία ανανεώνεται κατά τη δική της διάρκεια και οι υπενθυμίσεις σταματούν.', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)); ?>);">
        <?php foreach ($g as $x): ?><input type="hidden" name="ids[]" value="<?php echo (int) $x->id; ?>"><?php endforeach; ?>
        <input type="hidden" name="client_id" value="<?php echo (int) $c->id; ?>"><?php echo HTMLHelper::_('form.token'); ?>
        <button class="btn btn-sm btn-primary"><?php echo count($g) > 1 ? 'Πληρώθηκαν όλες' : 'Πληρώθηκε'; ?></button></form></div>
  </div>
  <?php endforeach; ?>
  <?php if ($this->preview): ?>
  <div id="sp-n-preview"><dl class="sp-n-meta"><dt>Προς</dt><dd><?php echo $e($this->preview['to']); ?></dd><dt>Θέμα</dt><dd><?php echo $e($this->preview['subject']); ?></dd></dl>
  <?php echo NotifyUi::preview($this->preview['body']); ?></div>
  <?php endif; ?>
</div>
<div class="sp-card" data-tab="reminders" id="sp-n-remind">
  <h2>Χειροκίνητη υπενθύμιση ανανέωσης</h2>
  <?php if (!$this->remindable): ?><p class="text-muted">Ο πελάτης δεν έχει ενεργές υπηρεσίες με ημερομηνία λήξης.</p><?php else: ?>
  <p class="sp-n-help">Επιλέξτε ποιες υπηρεσίες θα μπουν <b>σε ένα μήνυμα</b>: όσες τσεκάρετε, ανεξάρτητα από το πόσο απέχουν οι λήξεις τους. Κάθε υπηρεσία γράφεται με τη σωστή διατύπωση (λήγει / λήγει σήμερα / έληξε) και μπαίνει στην οικονομική σύνοψη.</p>
  <form method="post" action="<?php echo $e(OfferHelper::url('task=notify.remindNow', false)); ?>">
   <div class="sp-n-checklist">
    <?php foreach ($this->remindable as $x): ?>
    <label class="sp-check"><input type="checkbox" name="ids[]" value="<?php echo (int) $x->id; ?>" <?php echo in_array((int) $x->id, $this->remindSelected, true) ? 'checked' : ''; ?>>
      <span><strong><?php echo $e(Notify::serviceFull($x)); ?></strong> <?php echo NotifyUi::expiry($x->expiry_date, $x->status); ?><?php if ($x->price !== null): ?> <small class="text-muted"><?php echo $e(Notify::money($x->price)); ?> + ΦΠΑ</small><?php endif; ?></span></label>
    <?php endforeach; ?>
   </div>
   <input type="hidden" name="client_id" value="<?php echo (int) $c->id; ?>"><input type="hidden" name="back" value="section=clients&id=<?php echo (int) $c->id; ?>">
   <?php echo HTMLHelper::_('form.token'); ?>
   <div class="sp-n-actions">
    <button class="btn btn-outline-primary" formaction="<?php echo $e(NotifyUi::url('section=clients&id=' . (int) $c->id, false) . '#sp-n-remind'); ?>" onclick="this.form.querySelectorAll('input[name=&quot;ids[]&quot;]').forEach(function(i){i.name='rp_ids[]';});">Προεπισκόπηση</button>
    <button class="btn btn-primary" onclick="return this.form.querySelector('input[name=&quot;ids[]&quot;]:checked') ? confirm('Αποστολή της υπενθύμισης στο <?php echo $e(addslashes($c->email)); ?>;') : (alert('Επιλέξτε τουλάχιστον μία υπηρεσία.'), false);">Αποστολή τώρα</button>
   </div>
  </form>
  <?php if ($this->remindPreview): ?>
  <dl class="sp-n-meta"><dt>Προς</dt><dd><?php echo $e($c->email); ?></dd><dt>Θέμα</dt><dd><?php echo $e($this->remindPreview['subject']); ?></dd></dl>
  <?php echo NotifyUi::preview($this->remindPreview['body']); ?>
  <?php endif; ?>
  <?php endif; ?>
</div>
<?php $payments = Notify::clientRenewals((int) $c->id, 500); $invoices = Notify::clientInvoices($c); ?>
<?php if (!$payments && !$invoices): ?><div class="sp-card" data-tab="payments" id="sp-n-payments"><h2>Πληρωμές &amp; ανανεώσεις</h2><p class="text-muted">Δεν έχουν καταχωριστεί πληρωμές για αυτόν τον πελάτη.</p></div><?php endif; ?>
<?php if ($payments || $invoices): ?>
<div class="sp-card" data-tab="payments" id="sp-n-payments">
  <h2>Πληρωμές &amp; ανανεώσεις</h2>
  <p class="sp-n-help">Αν καταχωρήσατε πληρωμή κατά λάθος, πατήστε «Αναίρεση»: η υπηρεσία επιστρέφει στην προηγούμενη λήξη και οι υπενθυμίσεις συνεχίζουν. Αναιρείται η τελευταία πληρωμή κάθε υπηρεσίας, εφόσον η λήξη δεν άλλαξε από τότε.</p>
  <div class="table-responsive"><table class="table sp-offer-table">
   <thead><tr><th>Πληρωμή</th><th>Υπηρεσία</th><th>Λήξη πριν</th><th>Νέα λήξη</th><th class="sp-num">Ποσό</th><th></th></tr></thead>
   <tbody><?php foreach ($payments as $r): ?><tr><td><?php echo $e(Notify::dateGr($r->paid_on)); ?></td><td><?php echo $e(Notify::serviceFull($r)); ?><?php if ($r->note !== ''): ?><br><small class="text-muted"><?php echo $e($r->note); ?></small><?php endif; ?></td>
    <td><?php echo $e(Notify::dateGr($r->old_expiry)); ?></td><td><?php echo $e(Notify::dateGr($r->new_expiry)); ?></td><td class="sp-num"><?php if (!empty($r->complimentary)): ?><span class="sp-offer-status is-draft" title="Ανανεώθηκε χωρίς χρέωση· δεν μετρά στα σύνολα">Παραχώρηση</span><?php else: ?><?php echo $e(Notify::money($r->amount) ?: '—'); ?><?php endif; ?></td>
    <td class="sp-num sp-row-actions"><?php if (Notify::canUndo($r, $r->current_expiry)): ?><?php echo NotifyUi::button('undoRenewal', ['id' => $r->id, 'back' => 'section=clients&id=' . (int) $c->id], 'Αναίρεση', 'Αναίρεση της πληρωμής για ' . Notify::serviceFull($r) . '; Η λήξη θα επανέλθει στις ' . Notify::dateGr($r->old_expiry) . '.', 'btn btn-sm btn-outline-danger'); ?><?php endif; ?></td></tr><?php endforeach; ?></tbody>
  </table></div>
  <?php if ($invoices): ?>
  <h3 class="sp-cc-sub">Παραστατικά (υπενθυμίσεις πληρωμών)</h3>
  <div class="table-responsive"><table class="table sp-offer-table"><thead><tr><th>Παραστατικό</th><th>Ημερομηνία</th><th class="sp-num">Ποσό</th><th>Κατάσταση</th></tr></thead><tbody>
  <?php foreach ($invoices as $i): ?><tr><td><a href="<?php echo NotifyUi::url('section=invoices&id=' . (int) $i->id); ?>"><?php echo $e($i->invoice_number); ?></a></td><td><?php echo $e(Notify::dateGr($i->invoice_date)); ?></td><td class="sp-num"><?php echo $e(Notify::money($i->amount)); ?></td>
   <td><?php echo $i->status === 'paid' ? '<span class="sp-offer-status is-accepted">Εξοφλήθηκε ' . $e(Notify::dateGr($i->paid_on)) . '</span>' : '<span class="sp-offer-status is-rejected">Ανεξόφλητο</span>'; ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</div>
<?php endif; ?>
<div class="sp-card" data-tab="messages" id="sp-c-messages">
  <h2>Τελευταία μηνύματα</h2>
  <?php echo $this->loadTemplate('logtable'); ?>
</div>
<div class="sp-card" data-tab="details" id="sp-n-delete-client">
  <h2>Διαγραφή πελάτη</h2>
  <?php if ($activeCount > 0): ?>
  <p class="sp-n-help">Ο πελάτης έχει <b><?php echo $activeCount; ?></b> <?php echo $activeCount === 1 ? 'ενεργή υπηρεσία' : 'ενεργές υπηρεσίες'; ?>. Για να διαγραφεί, ακυρώστε ή διαγράψτε πρώτα τις υπηρεσίες του με «Διακοπή…» στον πίνακα Υπηρεσίες.</p>
  <button type="button" class="btn btn-outline-danger" disabled>Διαγραφή πελάτη</button>
  <?php else: ?>
  <p class="sp-n-help">Ο πελάτης δεν έχει ενεργές υπηρεσίες. Διαγράφονται μαζί οι υπηρεσίες, οι αναφορές και το ιστορικό μηνυμάτων του.</p>
  <?php echo NotifyUi::button('deleteClient', ['id' => $c->id], 'Διαγραφή πελάτη', 'Οριστική διαγραφή του πελάτη και όλων των δεδομένων του;', 'btn btn-outline-danger'); ?>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php if ($c): ?>
<script>
(function () {
  var root = document.querySelector('.sp-workspace'), tabs = document.querySelectorAll('.sp-cc-tabs [data-go]');
  if (!tabs.length) return;
  root.classList.add('sp-cc-tabbed');
  var key = 'sp-client-tab-<?php echo (int) $c->id; ?>';
  var show = function (t, scroll) {
    var ok = false;
    root.querySelectorAll('[data-tab]').forEach(function (el) { var on = el.getAttribute('data-tab') === t; el.classList.toggle('is-shown', on); ok = ok || on; });
    if (!ok) return false;
    tabs.forEach(function (b) { var on = b.getAttribute('data-go') === t; b.classList.toggle('is-active', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
    try { sessionStorage.setItem(key, t); } catch (e) {}
    if (scroll) document.querySelector('.sp-cc-tabs').scrollIntoView({block: 'nearest', behavior: 'smooth'});
    return true;
  };
  var fromHash = function () {
    var h = location.hash.slice(1); if (!h) return false;
    var el = document.getElementById(h); var p = el && el.closest('[data-tab]');
    return p ? show(p.getAttribute('data-tab'), false) : false;
  };
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-go]'); if (!b) return;
    ev.preventDefault(); show(b.getAttribute('data-go'), b.tagName === 'A');
  });
  window.addEventListener('hashchange', fromHash);
  var saved = null; try { saved = sessionStorage.getItem(key); } catch (e) {}
  if (!fromHash()) show(saved || 'services', false);
})();
</script>
<?php endif; ?>
