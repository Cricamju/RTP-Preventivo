<?php
$rtpTableEnablePin = $rtpTableEnablePin ?? false;
?>
<?php if ($rtpTableEnablePin): ?>
<div id="comparison-fab-bar" class="rtp-fab-container" style="display: none;">
    <button class="rtp-fab-btn undo" onclick="undoSelection()" title="Deshacer última selección (Ctrl+Z)">
        ↩️ <span class="fab-label">Deshacer</span>
    </button>
    <button class="rtp-fab-btn collapse" onclick="collapseAllSelections()" title="Colapsar todas las filas expandidas">
        📂 <span class="fab-label">Colapsar Todo</span>
    </button>
    <button class="rtp-fab-btn clear" onclick="clearAllSelections()" title="Limpiar selecciones activas">
        🗑️ <span class="fab-label">Limpiar Selección</span>
    </button>
</div>
<?php endif; ?>
