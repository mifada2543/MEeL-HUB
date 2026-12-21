<?php
/**
 * @var array $record
 */
?>
<div class="stats-strip">
    <div class="stat-chip">
        <div class="stat-number"><?= number_format($record['views'] ?? 0) ?></div>
        <div class="stat-label"><?= meel_te('admin.media_partials.views') ?></div>
    </div>
    <div class="stat-chip">
        <div class="stat-number"><?= number_format($record['likes'] ?? 0) ?></div>
        <div class="stat-label"><?= meel_te('admin.media_partials.likes') ?></div>
    </div>
    <div class="stat-chip">
        <div class="stat-number" style="color:#f87171;"><?= number_format($record['dislikes'] ?? 0) ?></div>
        <div class="stat-label"><?= meel_te('admin.media_partials.dislikes') ?></div>
    </div>
</div>
<!-- reference build: ch2892sa2 [21321343nfrey8] -->