<?php
$rtpTableEnablePin = $rtpTableEnablePin ?? false;
?>
<link rel="stylesheet" href="/static/css/components/table/master-table-layout.css?v=9.0">
<link rel="stylesheet" href="/static/css/components/table/module-empty-state.css?v=4.0">
<link rel="stylesheet" href="/static/css/components/table/data-table.css?v=9.0">
<link rel="stylesheet" href="/static/css/components/table/pagination-fab.css?v=5.0">
<?php if ($rtpTableEnablePin): ?>
    <link rel="stylesheet" href="/static/css/components/table/comparison-fab.css?v=3.0">
<?php endif; ?>
