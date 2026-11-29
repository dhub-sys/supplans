<?php
\defined('_JEXEC') or die;
use Support\Component\Supportplans\Site\Helper\Notify;
use Support\Component\Supportplans\Site\Helper\NotifyUi;
use Support\Component\Supportplans\Site\Helper\Sites;

$e = [NotifyUi::class, 'e'];
?>
<section class="sp-dashboard-head">
  <div><span class="sp-eyebrow">Συντήρηση sites</span><h1>Ιστορικό ενημερώσεων</h1><p>Κάθε μαζική ενημέρωση ανά ημερομηνία: τι ενημερώθηκε και σε πόσα sites. Οι πελάτες ενημερώνονται συγκεντρωτικά με τη μηνιαία σύνοψη.</p></div>
  <a class="sp-primary-action" href="<?php echo NotifyUi::url('section=siteupdates'); ?>">↻ Νέες ενημερώσεις</a>
</section>
<div class="sp-card">
  <h2>Εισαγωγή ενημερώσεων από Excel (και με παλιές ημερομηνίες)</h2>
  <p class="sp-n-help">Για ενημερώσεις που έχουν ήδη γίνει, π.χ. όλου του μήνα: μία γραμμή ανά ενημέρωση, <code>Ημερομηνία | Site | Στοιχείο | Από έκδοση | Νέα έκδοση</code>. Με <b>κενό Site</b> η γραμμή ισχύει για <b>όλα τα sites</b> που έχουν το στοιχείο. Οι ενημερώσεις καταγράφονται με την ημερομηνία τους και μπαίνουν στην επόμενη σύνοψη προς τους πελάτες. Το πρότυπο περιέχει και φύλλο με όλα τα στοιχεία, γραμμένα ακριβώς όπως στα sites.</p>
  <div class="sp-n-actions">
    <form method="post" action="<?php echo $e(\Support\Component\Supportplans\Site\Helper\OfferHelper::url('task=sites.updatesTemplate', false)); ?>"><?php echo \Joomla\CMS\HTML\HTMLHelper::_('form.token'); ?><button class="btn btn-outline-secondary">⬇ Πρότυπο Excel</button></form>
    <form method="post" enctype="multipart/form-data" class="sp-n-filters" action="<?php echo $e(\Support\Component\Supportplans\Site\Helper\OfferHelper::url('task=sites.importUpdates', false)); ?>">
      <input type="file" name="sheet" accept=".xlsx,.csv" required><?php echo \Joomla\CMS\HTML\HTMLHelper::_('form.token'); ?><button class="btn btn-primary">⬆ Εισαγωγή ενημερώσεων</button>
    </form>
  </div>
</div>
<div class="sp-card">
  <div class="table-responsive"><table class="table sp-offer-table">
    <thead><tr><th>Τίτλος</th><th>Ενημερώσεις</th><th>Κατάσταση</th><th class="sp-center">Sites</th><th class="sp-center">Άμεσα μηνύματα</th><th>Ημερομηνία ενημέρωσης</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($this->rows as $r): $entries = json_decode((string) $r->entries, true) ?: []; ?>
      <tr>
        <td><a href="<?php echo NotifyUi::url('section=rounds&id=' . (int) $r->id); ?>"><strong><?php echo $e($r->title); ?></strong></a></td>
        <td><small><?php echo $e(implode(', ', array_map(static fn($x) => $x['n'] . ' ' . $x['v'], array_slice($entries, 0, 4))) . (count($entries) > 4 ? ' +' . (count($entries) - 4) : '')); ?></small></td>
        <td><?php echo NotifyUi::status(['applied' => 'suspended', 'logged' => 'active'][$r->status] ?? $r->status, Sites::ROUND_STATUSES + ['active' => 'Καταγράφηκε', 'suspended' => 'Χωρίς ενημέρωση πελάτη', 'applying' => 'Σε εξέλιξη']); ?></td>
        <td class="sp-center"><?php echo (int) $r->sites; ?></td>
        <td class="sp-center"><?php echo (int) $r->messages; ?></td>
        <td><?php echo $e(!empty($r->update_date) ? Notify::dateGr($r->update_date) : Notify::datetimeGr($r->applied ?: $r->created)); ?></td>
        <td class="sp-num sp-row-actions"><a class="btn btn-sm btn-outline-primary" href="<?php echo NotifyUi::url('section=rounds&id=' . (int) $r->id); ?>"><?php echo $r->status === 'draft' ? 'Συνέχεια' : 'Προβολή'; ?></a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$this->rows): ?><tr><td colspan="7" class="text-muted">Δεν υπάρχουν ενημερώσεις ακόμα.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
