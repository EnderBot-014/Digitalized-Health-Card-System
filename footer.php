        </main>
    </div><!-- /.main -->
</div><!-- /.app -->

<?php $tip = section_tips($tipKey ?? ($activeNav ?? 'dashboard')); ?>
<button type="button" class="tips-fab" id="tipsBtn" aria-haspopup="dialog" aria-label="Tips for this page" title="Tips">
    <?= icon('help', 28) ?>
</button>
<div class="modal" id="tipsModal" hidden>
    <div class="modal-backdrop" data-close></div>
    <div class="modal-box tips-box" role="dialog" aria-modal="true" aria-labelledby="tipsTitle">
        <button type="button" class="icon-btn modal-x" data-close aria-label="Close"><?= icon('x', 18) ?></button>
        <div class="tips-badge"><?= icon('help', 22) ?></div>
        <h2 id="tipsTitle"><?= e($tip['title']) ?></h2>
        <h3>What is this section?</h3>
        <?php foreach ($tip['overview'] as $para): ?>
            <p><?= e($para) ?></p>
        <?php endforeach; ?>
        <div class="tip-callout">
            <strong>Quick tip</strong>
            <p><?= e($tip['tip']) ?></p>
        </div>
        <div class="form-actions"><button type="button" class="btn btn-primary" data-close>Got it</button></div>
    </div>
</div>

<script src="assets/js/script.js"></script>
</body>
</html>
