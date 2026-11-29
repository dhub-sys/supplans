<?php
\defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Uri\Uri;
use Support\Component\Supportplans\Site\Helper\Notify;
use Support\Component\Supportplans\Site\Helper\NotifyUi;
use Support\Component\Supportplans\Site\Helper\OfferHelper;

$e = [NotifyUi::class, 'e'];
$v = static fn($k) => (string) Notify::setting($k);
$me = (string) Factory::getApplication()->getSession()->get('supportplans.auth.email', '');
$vars = '<code>{greeting}</code> <code>{client_name}</code> <code>{client_company}</code> <code>{company}</code> <code>{service}</code> <code>{label}</code> <code>{expiry_date}</code> <code>{days_left}</code> <code>{expiry_phrase}</code> <code>{price}</code> <code>{duration}</code> <code>{price_line}</code>';
?>
<div class="sp-standalone-actions sp-offer-actions"><button type="button" class="btn btn-primary" onclick="spSubmit('notify.saveSettings')">Αποθήκευση ρυθμίσεων</button></div>
<form action="<?php echo $e(OfferHelper::url('task=notify.saveSettings', false)); ?>" method="post" id="adminForm" enctype="multipart/form-data">
 <div class="sp-card">
  <h2>Αποστολέας</h2>
  <div class="sp-grid">
   <label>Όνομα αποστολέα<input name="notify_from_name" value="<?php echo $e($v('notify_from_name')); ?>" placeholder="<?php echo $e(Notify::brandName()); ?>"></label>
   <label>Email αποστολέα<input type="email" name="notify_from_email" value="<?php echo $e($v('notify_from_email')); ?>" placeholder="<?php echo $e(Factory::getApplication()->get('mailfrom')); ?>"></label>
   <label>Reply-To<input type="email" name="notify_reply_to" value="<?php echo $e($v('notify_reply_to')); ?>"></label>
   <label>Γενική προσφώνηση <code>{greeting}</code><input name="notify_greeting" value="<?php echo $e($v('notify_greeting')); ?>" placeholder="Αγαπητέ/ή πελάτη"></label>
   <label>Κρυφή κοινοποίηση υπενθυμίσεων<input type="email" name="notify_bcc" value="<?php echo $e($v('notify_bcc')); ?>" placeholder="αντίγραφο σε εσάς"></label>
  </div>
  <div class="sp-cc-archive" id="sp-archive">
   <label>📥 Κεντρικό αρχείο μηνυμάτων<input type="email" name="notify_archive_email" value="<?php echo $e($v('notify_archive_email')); ?>" placeholder="π.χ. archive@…"></label>
   <p class="sp-n-help">Κρυφό αντίγραφο (Bcc) <b>κάθε</b> μηνύματος προς πελάτες: υπενθυμίσεις ανανέωσης και πληρωμών, προσφορές, προτάσεις δομής, πακέτα, αναφορές, ευχές, αποστολές, ενημερώσεις sites. Δεν περιλαμβάνονται οι κωδικοί μίας χρήσης (OTP) και τα δοκιμαστικά. Κενό = χωρίς αρχείο.</p>
  </div>
  <p class="sp-n-help">Κενά πεδία = οι ρυθμίσεις email του Joomla (Καθολική ρύθμιση → Διακομιστής → Ταχυδρομείο). Χρησιμοποιήστε SMTP και διεύθυνση στο domain σας, με σωστά SPF, DKIM και DMARC, ώστε τα μηνύματα να μην πηγαίνουν στα spam.</p>
 </div>
 <div class="sp-card" id="sp-doc-senders">
  <h2>Αποστολείς εγγράφων</h2>
  <p class="sp-n-help">Αποστολέας για τα έγγραφα που στέλνετε με «Αποστολή με email». Όσα πεδία μείνουν κενά παίρνουν τις τιμές του «Αποστολέας» παραπάνω. Η κρυφή κοινοποίηση στέλνει αντίγραφο κάθε αποστολής (π.χ. στο λογιστήριο). Το email αποστολέα πρέπει να επιτρέπεται από τον mail server σας (ίδιο domain / SPF).</p>
  <p class="sp-n-help">Ο αποστολέας των <b>ευχών και μαζικών αποστολών</b> ορίζεται στο <a href="<?php echo NotifyUi::url('section=greetsettings'); ?>">Ευχές &amp; Αποστολές → Ρυθμίσεις ευχών</a>.</p>
  <?php foreach (['offer' => 'Προσφορές', 'structure' => 'Προτάσεις δομής', 'plan' => 'Πακέτα', 'invoice' => 'Υπενθυμίσεις πληρωμών'] as $dt => $dl): ?>
  <h3 class="sp-doc-sender-title"><?php echo $e($dl); ?></h3>
  <div class="sp-grid">
   <label>Όνομα αποστολέα<input name="doc_<?php echo $dt; ?>_from_name" value="<?php echo $e($v('doc_' . $dt . '_from_name')); ?>" placeholder="<?php echo $e($v('notify_from_name') ?: Notify::brandName()); ?>"></label>
   <label>Email αποστολέα<input type="email" name="doc_<?php echo $dt; ?>_from_email" value="<?php echo $e($v('doc_' . $dt . '_from_email')); ?>" placeholder="<?php echo $e($v('notify_from_email') ?: Factory::getApplication()->get('mailfrom')); ?>"></label>
   <label>Reply-To<input type="email" name="doc_<?php echo $dt; ?>_reply_to" value="<?php echo $e($v('doc_' . $dt . '_reply_to')); ?>" placeholder="<?php echo $e($v('notify_reply_to')); ?>"></label>
   <label>Κρυφή κοινοποίηση<input type="email" name="doc_<?php echo $dt; ?>_bcc" value="<?php echo $e($v('doc_' . $dt . '_bcc')); ?>" placeholder="αντίγραφο σε εσάς"></label>
  </div>
  <?php endforeach; ?>
 </div>
 <?php $mailLogo = Notify::emailLogoUrl(); $brandLogo = OfferHelper::assetUrl((string) $this->params->get('brand_logo', '')); ?>
 <div class="sp-card">
  <h2>Λογότυπο &amp; γραμματοσειρά στα email</h2>
  <div class="sp-grid">
   <label>Γραμματοσειρά (web font)<?php echo NotifyUi::select('notify_font', array_map(static fn($f) => $f['label'], Notify::FONTS), (string) Notify::setting('notify_font')); ?></label>
   <label>Γραμματοσειρά για Outlook (Windows)<?php echo NotifyUi::select('notify_font_outlook', array_map(static fn($f) => $f['label'], Notify::OUTLOOK_FONTS), (string) Notify::setting('notify_font_outlook')); ?></label>
  </div>
  <p class="sp-n-help">Η web font εμφανίζεται σε Apple Mail, iPhone, Outlook για Mac και πολλά Android· το Gmail δείχνει Arial. Το Outlook για Windows δεν φορτώνει web fonts και χρησιμοποιεί τη δική του επιλογή: το <b>Aptos</b> υπάρχει στο Microsoft 365 / νέο Outlook· αν οι πελάτες σας έχουν παλιότερα Office (2016/2019), το <b>Calibri</b> είναι η ασφαλής επιλογή.</p>
  <p class="sp-n-help">Εμφανίζεται πάνω δεξιά σε κάθε email. Το Gmail και το Outlook <b>δεν δείχνουν λογότυπα SVG</b>, γι' αυτό τα email χρειάζονται PNG ή JPG.</p>
  <div class="sp-n-logo-row">
   <div class="sp-n-logo-box"><?php if ($mailLogo !== ''): ?><img id="sp-n-logo-current" src="<?php echo $e($mailLogo); ?>" alt=""><?php else: ?><span class="text-muted" id="sp-n-logo-current">Χωρίς λογότυπο — εμφανίζεται η επωνυμία</span><?php endif; ?></div>
   <div>
    <?php if (Notify::brandLogoIsSvg() && $brandLogo !== ''): ?>
    <p><button type="button" class="btn btn-outline-primary" id="sp-n-logo-make" data-src="<?php echo $e($brandLogo); ?>">Δημιουργία PNG από το λογότυπο του Dashboard</button></p>
    <?php endif; ?>
    <label class="sp-field-label">ή ανεβάστε PNG / JPG<br><input type="file" name="notify_email_logo_upload" accept="image/png,image/jpeg,image/gif"></label>
    <?php if ((string) $this->params->get('notify_email_logo', '') !== ''): ?><p><label class="sp-check"><input type="checkbox" name="notify_email_logo_remove" value="1"> Αφαίρεση του λογοτύπου email</label></p><?php endif; ?>
    <input type="hidden" name="notify_email_logo_data" id="sp-n-logo-data" value="">
    <p class="sp-n-help" id="sp-n-logo-msg"></p>
   </div>
  </div>
 </div>
 <script>
 (function () {
   var btn = document.getElementById('sp-n-logo-make'); if (!btn) return;
   btn.addEventListener('click', function () {
     var img = new Image(), msg = document.getElementById('sp-n-logo-msg');
     img.onload = function () {
       // 2× the 44px header height, so the logo stays sharp on retina screens.
       var h = 88, w = Math.round((img.naturalWidth || img.width || 200) * h / (img.naturalHeight || img.height || 44));
       if (w > 1200) { w = 1200; h = Math.round(w * (img.naturalHeight || 44) / (img.naturalWidth || 200)); }
       var c = document.createElement('canvas'); c.width = w; c.height = h;
       c.getContext('2d').drawImage(img, 0, 0, w, h);
       var url = c.toDataURL('image/png');
       document.getElementById('sp-n-logo-data').value = url;
       var cur = document.getElementById('sp-n-logo-current'), box = cur.parentNode, n = document.createElement('img');
       n.id = 'sp-n-logo-current'; n.src = url; box.replaceChild(n, cur);
       msg.textContent = 'Το PNG δημιουργήθηκε. Πατήστε «Αποθήκευση ρυθμίσεων» για να μπει στα email.';
     };
     img.onerror = function () { msg.textContent = 'Το λογότυπο δεν φορτώθηκε. Ανεβάστε ένα PNG.'; };
     img.src = btn.dataset.src;
   });
 })();
 </script>
 <div class="sp-card">
  <h2>Υπενθυμίσεις &amp; ουρά</h2>
  <div class="sp-grid">
   <label>Ημέρες υπενθύμισης (προεπιλογή)<input name="notify_reminder_days" value="<?php echo $e($v('notify_reminder_days')); ?>"></label>
   <label>Ώρα αποστολής αυτόματων υπενθυμίσεων<input type="time" name="notify_send_time" value="<?php echo $e(Notify::sendTimeLabel()); ?>"></label>
   <?php $tzOwn = (string) $this->params->get('notify_timezone', ''); $tzJ = Notify::joomlaTz()->getName(); ?>
   <label>Ζώνη ώρας αποστολών<select name="notify_timezone">
    <option value="">Του Joomla (<?php echo $e($tzJ); ?>)</option>
    <?php foreach (\DateTimeZone::listIdentifiers() as $tzId): ?><option value="<?php echo $e($tzId); ?>"<?php echo $tzOwn === $tzId ? ' selected' : ''; ?>><?php echo $e($tzId); ?></option><?php endforeach; ?>
   </select><small class="sp-n-help">Τώρα: <b><?php echo $e((new \DateTimeImmutable('now', Notify::tz()))->format('H:i')); ?></b> (<?php echo $e(Notify::tz()->getName()); ?>). Για Ελλάδα: Europe/Athens.</small></label>
   <label>Μηνύματα ανά εκτέλεση<input type="number" min="1" max="200" name="notify_batch_size" value="<?php echo (int) $v('notify_batch_size'); ?>"></label>
   <label>Συνδυασμός λήξεων έως (ημέρες)<input type="number" min="0" max="60" name="notify_group_days" value="<?php echo (int) $v('notify_group_days'); ?>"></label>
   <label>Φ.Π.Α. (%)<input name="notify_vat_rate" inputmode="decimal" value="<?php echo $e(str_replace('.', ',', $v('notify_vat_rate'))); ?>"></label>
   <label class="sp-wide">Υποσέλιδο email<textarea name="notify_footer" rows="3" placeholder="Κενό = τα στοιχεία επιχείρησης από τις Ρυθμίσεις"><?php echo $e($v('notify_footer')); ?></textarea></label>
  </div>
  <p class="sp-n-help">Ημέρες χωρισμένες με κόμμα: <code>0</code> = την ημέρα λήξης, αρνητικό = μετά τη λήξη. Κάθε υπηρεσία του καταλόγου ή του πελάτη μπορεί να έχει δικές της. Κάθε υπενθύμιση στέλνεται μία φορά· αν η εργασία δεν τρέξει για μέρες, στέλνεται μόνο η πιο πρόσφατη.</p>
  <p class="sp-n-help"><b>Ώρα αποστολής:</b> οι αυτόματες υπενθυμίσεις ανανέωσης ετοιμάζονται από αυτή την ώρα και μετά (ώρα site: <?php echo $e(\Joomla\CMS\Factory::getApplication()->get('offset', 'UTC')); ?>), μία φορά την ημέρα, και φεύγουν στις επόμενες εκτελέσεις της εργασίας (κάθε 5 λεπτά, <?php echo (int) $v('notify_batch_size'); ?> μηνύματα τη φορά). Αν η εργασία δεν τρέξει ακριβώς τότε, στέλνονται στην πρώτη εκτέλεση μετά. Κενό = οποιαδήποτε ώρα. Χειροκίνητες υπενθυμίσεις, αναφορές και αποστολές φεύγουν αμέσως.</p>
  <p class="sp-n-help"><b>Συνδυασμός:</b> υπηρεσίες του ίδιου πελάτη που λήγουν σε απόσταση έως τόσες ημέρες μεταξύ τους (π.χ. domain 24/2 και hosting 25/2) στέλνονται σε ένα μήνυμα. Οι ημέρες υπενθύμισης μετρούν από την πρώτη λήξη της ομάδας. <code>0</code> = μόνο ίδια ημερομηνία. Οι τιμές των υπηρεσιών είναι προ ΦΠΑ· το email δείχνει αξία, ΦΠΑ και σύνολο.</p>
 </div>
 <div class="sp-card">
  <h2>Πρότυπο: Υπενθύμιση ανανέωσης</h2>
  <div class="sp-grid">
   <label class="sp-wide">Θέμα – πριν τη λήξη<input name="notify_renewal_subject" value="<?php echo $e($v('notify_renewal_subject')); ?>"></label>
   <label class="sp-wide">Θέμα – λήγει σήμερα<input name="notify_subject_today" value="<?php echo $e($v('notify_subject_today')); ?>"></label>
   <label class="sp-wide">Θέμα – έχει λήξει<input name="notify_subject_after" value="<?php echo $e($v('notify_subject_after')); ?>"></label>
   <label>Διατύπωση πριν τη λήξη<input name="notify_phrase_before" value="<?php echo $e($v('notify_phrase_before')); ?>"></label>
   <label>Διατύπωση την ημέρα λήξης<input name="notify_phrase_today" value="<?php echo $e($v('notify_phrase_today')); ?>"></label>
   <label>Διατύπωση μετά τη λήξη<input name="notify_phrase_after" value="<?php echo $e($v('notify_phrase_after')); ?>"></label>
   <label class="sp-wide">Εισαγωγή – μία υπηρεσία<input name="notify_intro_single" value="<?php echo $e($v('notify_intro_single')); ?>"></label>
   <label class="sp-wide">Εισαγωγή – πολλές υπηρεσίες (ακολουθεί λίστα)<input name="notify_intro_multi" value="<?php echo $e($v('notify_intro_multi')); ?>"></label>
   <div class="sp-wide sp-field"><span class="sp-field-label">Κείμενο μετά τη λήξη (γενικό)</span><textarea name="notify_expired_text" rows="5" data-sp-editor><?php echo $e($v('notify_expired_text')); ?></textarea></div>
   <label class="sp-wide">Φράση από τη 2η υπενθύμιση (μία υπηρεσία) <code>{paid_notice}</code><input name="notify_paid_notice" value="<?php echo $e($v('notify_paid_notice')); ?>"></label>
   <label class="sp-wide">Φράση από τη 2η υπενθύμιση (πολλές υπηρεσίες)<input name="notify_paid_notice_multi" value="<?php echo $e($v('notify_paid_notice_multi')); ?>"></label>
   <label class="sp-wide">Φράση στις υπενθυμίσεις μετά τη λήξη<input name="notify_paid_notice_after" value="<?php echo $e($v('notify_paid_notice_after')); ?>"></label>
   <div class="sp-wide sp-field"><span class="sp-field-label">Κείμενο email</span><textarea name="notify_renewal_body" rows="14" data-sp-editor><?php echo $e($v('notify_renewal_body')); ?></textarea></div>
   <?php echo NotifyUi::englishFields([
       'notify_greeting' => ['Γενική προσφώνηση {greeting}'],
       'notify_renewal_subject' => ['Θέμα – πριν τη λήξη'], 'notify_subject_today' => ['Θέμα – λήγει σήμερα'], 'notify_subject_after' => ['Θέμα – έχει λήξει'],
       'notify_phrase_before' => ['Διατύπωση πριν τη λήξη'], 'notify_phrase_today' => ['Διατύπωση την ημέρα λήξης'], 'notify_phrase_after' => ['Διατύπωση μετά τη λήξη'],
       'notify_intro_single' => ['Εισαγωγή – μία υπηρεσία'], 'notify_intro_multi' => ['Εισαγωγή – πολλές υπηρεσίες'],
       'notify_expired_text' => ['Κείμενο μετά τη λήξη (γενικό)', 'editor', 5],
       'notify_paid_notice' => ['Φράση από τη 2η υπενθύμιση (μία υπηρεσία)'], 'notify_paid_notice_multi' => ['Φράση από τη 2η υπενθύμιση (πολλές υπηρεσίες)'], 'notify_paid_notice_after' => ['Φράση μετά τη λήξη'],
       'notify_renewal_body' => ['Κείμενο email', 'editor', 14],
   ], 'Τα ονόματα των υπηρεσιών στέλνονται όπως είναι στον κατάλογο. Τα σταθερά μέρη (πίνακες, ημερομηνίες, «expires in…», σύνδεσμος διαγραφής) μεταφράζονται αυτόματα.'); ?>
  </div>
  <?php if (strpos($v('notify_renewal_body'), '{services_status}') === false): ?><p class="sp-n-warning">Το κείμενο δεν περιέχει <code>{services_status}</code>: στις συνδυαστικές υπενθυμίσεις δεν θα φαίνονται όλες οι υπηρεσίες.</p><?php endif; ?>
  <p class="sp-n-help"><b>Διατυπώσεις:</b> επιλέγονται αυτόματα για κάθε υπηρεσία ανάλογα με την ημερομηνία: πριν, την ημέρα ή μετά τη λήξη. Μεταβλητές <code>{date}</code> (ημερομηνία λήξης) και <code>{days}</code>. Το θέμα ακολουθεί την πιο επείγουσα υπηρεσία του μηνύματος (<code>{services}</code> = οι υπηρεσίες, <code>{date}</code> = η πρώτη λήξη).</p>
  <p class="sp-n-help"><b>Εισαγωγή:</b> <code>{service_full}</code> (υπηρεσία και domain) <code>{phrase}</code> (η διατύπωση). Με πολλές υπηρεσίες ακολουθεί λίστα «υπηρεσία: διατύπωση».</p>
  <p class="sp-n-help"><b>Κείμενο μετά τη λήξη:</b> μπαίνει μόνο για υπηρεσίες που έχουν λήξει. Κάθε υπηρεσία του καταλόγου μπορεί να έχει δικό της κείμενο (π.χ. τι παθαίνει το project αν λήξει το domain ή το hosting)· αλλιώς χρησιμοποιείται αυτό.</p>
  <p class="sp-n-help"><b>Προσφώνηση:</b> <code>{greeting}</code> = η προσφώνηση του πελάτη (καρτέλα πελάτη) ή, αν δεν έχει, η γενική (π.χ. «Αγαπητέ/ή πελάτη»). <b>{paid_notice}</b>: στην 1η υπενθύμιση δεν μπαίνει τίποτα· από τη 2η (πριν ή την ημέρα της λήξης) η φράση «αγνοήστε», και μετά τη λήξη η φράση «επικοινωνήστε μαζί μας»· αν λείπει από το κείμενο, προστίθεται μετά τους λογαριασμούς.</p>
  <p class="sp-n-help"><b>Κείμενο email</b>, σε δική τους γραμμή: <code>{services_status}</code> (εισαγωγή και υπηρεσίες), <code>{expired_notice}</code> (κείμενα μετά τη λήξη), <code>{price_table}</code> (οικονομική σύνοψη: αξία, ΦΠΑ, σύνολο, όπως στις προσφορές), <code>{banks}</code> (τραπεζικοί λογαριασμοί από τις Ρυθμίσεις). Επίσης <code>{client_name}</code> <code>{client_company}</code> <code>{company}</code>.</p>
 </div>
 <div class="sp-card" id="sp-invoice-template">
  <h2>Πρότυπο: Υπενθύμιση πληρωμής</h2>
  <div class="sp-grid">
   <label>Προεπιλεγμένο διάστημα (ημέρες)<input type="number" name="notify_invoice_interval" min="1" max="365" value="<?php echo (int) Notify::setting('notify_invoice_interval'); ?>"></label>
   <label class="sp-wide">Θέμα<input name="notify_invoice_subject" value="<?php echo $e($v('notify_invoice_subject')); ?>"></label>
   <div class="sp-wide sp-field"><span class="sp-field-label">Κείμενο</span><textarea name="notify_invoice_body" rows="10" data-sp-editor><?php echo $e($v('notify_invoice_body')); ?></textarea></div>
   <?php echo NotifyUi::englishFields(['notify_invoice_subject' => ['Θέμα'], 'notify_invoice_body' => ['Κείμενο', 'editor', 10]]); ?>
  </div>
  <p class="sp-n-help">Μεταβλητές: <code>{greeting}</code> <code>{client_name}</code> <code>{invoice_number}</code> <code>{invoice_date}</code> <code>{amount}</code> <code>{days}</code> (ημέρες από το παραστατικό) <code>{reminder_no}</code> (α/α υπενθύμισης) <code>{company}</code>, και σε δική του γραμμή <code>{banks}</code> (τραπεζικοί λογαριασμοί). Το διάστημα μπορεί να αλλάξει σε κάθε παραστατικό.</p>
 </div>
 <div class="sp-card">
  <h2>Πρότυπο: Αναφορά maintenance</h2>
  <div class="sp-grid">
   <label class="sp-wide">Θέμα<input name="notify_report_subject" value="<?php echo $e($v('notify_report_subject')); ?>"></label>
   <div class="sp-wide sp-field"><span class="sp-field-label">Κείμενο</span><textarea name="notify_report_body" rows="12" data-sp-editor><?php echo $e($v('notify_report_body')); ?></textarea></div>
   <?php echo NotifyUi::englishFields(['notify_report_subject' => ['Θέμα'], 'notify_report_body' => ['Κείμενο', 'editor', 12]]); ?>
  </div>
  <p class="sp-n-help">Μεταβλητές: <?php echo $vars; ?> <code>{period}</code>, και σε δική τους γραμμή <code>{summary}</code> (σύνοψη εργασιών) και <code>{updates}</code> (πίνακας ενημερώσεων).</p>
 </div>
 <input type="hidden" name="task" value="notify.saveSettings">
 <?php echo HTMLHelper::_('form.token'); ?>
</form>
<div class="sp-card">
  <h2>Δοκιμαστική αποστολή</h2>
  <form method="post" action="<?php echo $e(OfferHelper::url('task=notify.sendTest', false)); ?>" class="sp-n-filters">
    <input type="email" name="to" required value="<?php echo $e($me); ?>">
    <?php echo NotifyUi::select('template', ['renewal' => 'Υπενθύμιση (μία υπηρεσία)', 'group' => 'Συνδυαστική υπενθύμιση (3 υπηρεσίες)', 'report' => 'Αναφορά maintenance', 'invoice' => 'Υπενθύμιση πληρωμής'], 'renewal'); ?>
    <label class="sp-check"><input type="checkbox" name="lang_en" value="1"> 🇬🇧 στα αγγλικά</label>
    <?php echo HTMLHelper::_('form.token'); ?><button class="btn btn-outline-primary">Αποστολή δοκιμαστικού</button>
  </form>
  <p class="sp-n-help">Στέλνει το αποθηκευμένο πρότυπο με ενδεικτικά στοιχεία.</p>
</div>
<div class="sp-card">
  <h2>Αυτόματη εκτέλεση</h2>
  <ol>
    <li>Joomla Administrator → <b>Σύστημα → Χρονοπρογραμματισμένες εργασίες → Νέα</b> → <b>Dashboard – Ειδοποιήσεις</b>. Επανάληψη: κάθε 5 λεπτά.</li>
    <li>Για αξιόπιστη εκτέλεση (ανεξάρτητα από επισκέψεις), cron στο hosting κάθε 5 λεπτά:<br><code>php <?php echo $e(JPATH_ROOT); ?>/cli/joomla.php scheduler:run --all</code><br>
    ή, αν δεν υπάρχει πρόσβαση σε PHP CLI, ενεργοποιήστε το Web Cron στις επιλογές των Χρονοπρογραμματισμένων εργασιών και καλέστε το URL του.</li>
  </ol>
  <p class="sp-n-help">Τελευταία εκτέλεση: <?php echo $e(Notify::datetimeGr((string) $this->params->get('notify_last_run', ''))); ?>.</p>
  <?php $si = Notify::schedulerInfo(); $tzName = Notify::tz()->getName(); $offH = Notify::tz()->getOffset(new \DateTime('now')) / 3600; $grH = (new \DateTimeZone('Europe/Athens'))->getOffset(new \DateTime('now')) / 3600; ?>
  <h3 class="sp-n-diag-title">Έλεγχος ώρας αποστολής</h3>
  <ul class="sp-n-diag">
   <li class="<?php echo $offH == $grH ? 'is-ok' : 'is-warn'; ?>"><b>Ζώνη ώρας:</b> <?php echo $e($tzName); ?> — τώρα <?php echo $e((new \DateTimeImmutable('now', Notify::tz()))->format('H:i')); ?>.
    <?php if ($offH != $grH): ?> Διαφέρει <?php echo $e(abs($grH - $offH)); ?> ώρ<?php echo abs($grH - $offH) == 1 ? 'α' : 'ες'; ?> από την ώρα Ελλάδας: οι <?php echo $e(Notify::sendTimeLabel() ?: '09:30'); ?> της ρύθμισης είναι <b><?php $t = Notify::sendTime() ?: [9, 30]; $m = ($t[0] * 60 + $t[1] + (int) round(($grH - $offH) * 60) + 1440) % 1440; echo sprintf('%02d:%02d', intdiv($m, 60), $m % 60); ?></b> ώρα Ελλάδας. Επιλέξτε «Europe/Athens» στη «Ζώνη ώρας αποστολών» παραπάνω.<?php endif; ?></li>
   <?php $task = $si['task']; ?>
   <?php if (!$task): ?><li class="is-warn"><b>Εργασία:</b> δεν βρέθηκε χρονοπρογραμματισμένη εργασία «Dashboard – Ειδοποιήσεις». Δημιουργήστε την (βήμα 1).</li>
   <?php else: $rules = json_decode((string) $task->execution_rules, true) ?: []; ?>
   <li class="<?php echo (int) $task->state === 1 ? 'is-ok' : 'is-warn'; ?>"><b>Εργασία:</b> <?php echo (int) $task->state === 1 ? 'ενεργή' : 'ανενεργή'; ?><?php if (($rules['rule-type'] ?? '') === 'interval-minutes'): ?>, κάθε <?php echo (int) $rules['interval-minutes']; ?> λεπτά<?php endif; ?>. Τελευταία εκτέλεση <?php echo $e(Notify::datetimeGr($task->last_execution)); ?>, επόμενη <?php echo $e(Notify::datetimeGr($task->next_execution)); ?>.</li>
   <?php endif; ?>
   <li class="<?php echo $si['lazy'] && !$si['webcron'] ? 'is-warn' : 'is-ok'; ?>"><b>Εκκίνηση:</b>
    <?php if ($si['lazy'] && !$si['webcron']): ?>με τον «Lazy Scheduler» του Joomla: η εργασία τρέχει <b>μόνο όταν κάποιος ανοίξει μια σελίδα του site</b>. Αν δεν υπάρχει επισκέψη στις <?php echo $e(Notify::sendTimeLabel() ?: '09:30'); ?>, τα μηνύματα φεύγουν με την πρώτη επόμενη επίσκεψη. Για ακριβή ώρα, βάλτε το cron του βήματος 2 στο hosting.
    <?php elseif ($si['webcron']): ?>Web Cron ενεργό (ακριβής ώρα, εφόσον το URL καλείται τακτικά από το hosting).
    <?php else: ?>Lazy Scheduler ανενεργός: η εργασία τρέχει από cron του hosting.<?php endif; ?></li>
  </ul>
  <?php if ($si['days']): ?>
  <table class="table sp-table sp-n-diag-days"><thead><tr><th>Ημέρα</th><th>Αυτόματα μηνύματα</th><th>Μπήκαν στην ουρά</th><th>Εστάλησαν</th><th>Χειροκίνητα</th></tr></thead><tbody>
   <?php foreach ($si['days'] as $d => $x): ?><tr><td><?php echo $e(Notify::dateGr($d)); ?></td><td><?php echo (int) ($x['n'] ?? 0); ?></td><td><?php echo $e($x['queued'] ?? '—'); ?></td><td><?php echo isset($x['first']) ? $e($x['first'] . ($x['last'] !== $x['first'] ? ' – ' . $x['last'] : '')) : '—'; ?></td><td><?php echo (int) ($x['manual'] ?? 0) ?: '—'; ?></td></tr><?php endforeach; ?>
  </tbody></table>
  <p class="sp-n-help">Υπενθυμίσεις, πληρωμές, ευχές και ενημερώσεις sites των τελευταίων 8 ημερών (όχι οι αποστολές/καμπάνιες). Όσα στέλνετε χειροκίνητα από το Dashboard μετρώνται χωριστά, στη στήλη «Χειροκίνητα» (από την έκδοση 1.39.5 και μετά). Αν η ώρα «Μπήκαν στην ουρά» είναι αργότερα από την ώρα αποστολής, η εργασία δεν έτρεξε στην ώρα της. Κάθε εκτέλεση στέλνει έως <?php echo (int) Notify::setting('notify_batch_size'); ?> μηνύματα.</p>
  <?php endif; ?>
</div>
