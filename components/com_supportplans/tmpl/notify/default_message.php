<?php
\defined('_JEXEC') or die;
use Support\Component\Supportplans\Site\Helper\Notify;
use Support\Component\Supportplans\Site\Helper\NotifyUi;

$e = [NotifyUi::class, 'e'];
$m = $this->selected;
?>
<div class="sp-standalone-actions sp-offer-actions"><a class="btn btn-outline-secondary" href="<?php echo NotifyUi::url('section=log'); ?>">← Ιστορικό</a>
<?php if (in_array($m->status, ['failed', 'cancelled'], true)): ?><?php echo NotifyUi::button('retry', ['id' => $m->id], 'Επανάληψη αποστολής', '', 'btn btn-outline-primary'); ?><?php endif; ?></div>
<div class="sp-card">
  <h2>Μήνυμα #<?php echo (int) $m->id; ?></h2>
  <dl class="sp-n-meta">
    <dt>Προς</dt><dd><?php echo $e($m->to_email); ?></dd>
    <dt>Θέμα</dt><dd><?php echo $e($m->subject); ?></dd>
    <dt>Τύπος</dt><dd><?php echo $e(Notify::KINDS[$m->kind] ?? $m->kind); ?></dd>
    <dt>Κατάσταση</dt><dd><?php echo NotifyUi::status($m->status, Notify::MESSAGE_STATUSES); ?> <?php echo $m->last_error ? '<small class="text-muted">' . $e($m->last_error) . '</small>' : ''; ?></dd>
    <dt>Προσπάθειες</dt><dd><?php echo (int) $m->attempts; ?></dd>
    <dt>Δημιουργία / Αποστολή</dt><dd><?php echo $e(Notify::datetimeGr($m->created)); ?> / <?php echo $e(Notify::datetimeGr($m->sent)); ?></dd>
  </dl>
  <?php echo NotifyUi::preview((string) $m->body); ?>
</div>
<?php if ($m->kind !== 'test' && in_array($m->status, ['sent', 'failed', 'cancelled'], true)): ?>
<?php $cl = (int) $m->client_id ? Notify::client((int) $m->client_id) : null; $current = $cl && $cl->email !== '' ? (string) $cl->email : (string) $m->to_email; ?>
<div class="sp-card">
  <h2>Αποστολή ξανά</h2>
  <p class="sp-n-help">Στέλνει τώρα ένα αντίγραφο αυτού του μηνύματος (ίδιο θέμα και κείμενο), π.χ. αν το email ήταν λάθος και το διορθώσατε στην καρτέλα του πελάτη.<?php if ($cl && strcasecmp($current, (string) $m->to_email) !== 0): ?> <b>Το email του πελάτη έχει αλλάξει από τότε</b> (στάλθηκε στο <?php echo $e($m->to_email); ?>).<?php endif; ?></p>
  <form method="post" action="<?php echo $e(\Support\Component\Supportplans\Site\Helper\OfferHelper::url('task=notify.resend', false)); ?>" class="sp-n-filters">
   <input type="email" name="to" required value="<?php echo $e($current); ?>" aria-label="Email παραλήπτη">
   <input type="hidden" name="id" value="<?php echo (int) $m->id; ?>"><?php echo \Joomla\CMS\HTML\HTMLHelper::_('form.token'); ?>
   <button class="btn btn-primary" onclick="return confirm('Αποστολή του μηνύματος στο ' + this.form.to.value + ';')">Αποστολή ξανά</button>
  </form>
</div>
<?php endif; ?>
