<?php $_dsv_ft = @filemtime(__DIR__.'/../css/design-system.css') ?: time(); ?>
<style>
.ds-footer {
    margin-left: var(--nav-w);
    padding: 16px 30px;
    border-top: 1px solid var(--border);
    background: var(--surface);
    color: var(--text-muted);
    font-size: 12px;
    text-align: center;
    transition: margin-left .28s ease, background .25s ease;
}
.ds-footer strong { color: var(--accent); }
.ds-footer.expanded { margin-left: 0 !important; }
@media (max-width: 768px) {
    .ds-footer { margin-left: 0 !important; padding: 14px 16px; }
}
</style>
<footer class="ds-footer" id="dsFooter">
    &copy; <?php echo date('Y'); ?> <strong>Autodoc Gerencial</strong> &bull; Sistema de gestão para despachantes
</footer>
<script>
/* Sincroniza footer com estado do sidebar */
(function(){
    function syncFooter(){
        var sb = document.getElementById('sidebar');
        var ft = document.getElementById('dsFooter');
        if (!ft) return;
        ft.classList.toggle('expanded', sb ? sb.classList.contains('collapsed') : false);
    }
    syncFooter();
    /* Observa mudanças de classe no sidebar */
    var sb = document.getElementById('sidebar');
    if (sb && window.MutationObserver) {
        new MutationObserver(syncFooter).observe(sb, { attributes: true, attributeFilter: ['class'] });
    }
})();
</script>
