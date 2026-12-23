<?php
// Download today's briefing as a PDF, the same file that is emailed in the morning.
require __DIR__ . '/../config.php';
require __DIR__ . '/../includes/briefing_pdf.php';
require_login();
$data = briefing_data(db());
$pdf = briefing_pdf($data);
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . briefing_filename($data) . '"');
header('Cache-Control: private, no-store');
echo $pdf;
