<?php
$rtpPaginationWrapperId = $rtpPaginationWrapperId ?? 'pagination-wrapper-container';
$rtpPaginationControlsId = $rtpPaginationControlsId ?? 'pagination-controls';
?>
<div class="pagination-wrapper module-pagination-hidden" id="<?= htmlspecialchars($rtpPaginationWrapperId) ?>">
    <div id="<?= htmlspecialchars($rtpPaginationControlsId) ?>" class="pagination-container"></div>
</div>
