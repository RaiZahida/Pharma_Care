<?php
/**
 * Draws the daily briefing as an A4 PDF with FPDF (lib/fpdf, free for any use).
 */
require_once __DIR__ . '/../lib/fpdf/fpdf.php';

class BriefingPdf extends FPDF
{
    private const PINE = [12, 59, 49];
    private const SOFT = [86, 109, 102];
    private const RED = [163, 42, 32];

    /** FPDF's built-in fonts only cover Western European letters. */
    public static function latin(string $value): string
    {
        return (string) iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $value);
    }

    public function Footer(): void
    {
        $this->SetY(-14);
        $this->SetFont('Helvetica', '', 9);
        $this->SetTextColor(...self::SOFT);
        $this->Cell(0, 6, self::latin(SITE_NAME . ', page ') . $this->PageNo() . ' of {nb}', 0, 0, 'C');
    }

    public function title(string $title, string $subtitle): void
    {
        $this->SetFillColor(...self::PINE);
        $this->Rect(0, 0, 210, 34, 'F');
        $this->SetTextColor(255, 255, 255);
        $this->SetXY(15, 9);
        $this->SetFont('Helvetica', 'B', 20);
        $this->Cell(0, 9, self::latin($title), 0, 2);
        $this->SetFont('Helvetica', '', 11);
        $this->Cell(0, 6, self::latin($subtitle));
        $this->SetY(42);
    }

    /** A row of [label, value, is it a warning]. */
    public function figures(array $figures): void
    {
        $width = 180 / count($figures);
        $y = $this->GetY();
        foreach ($figures as $i => [$label, $value, $warn]) {
            $this->SetXY(15 + $i * $width, $y);
            $this->SetFont('Helvetica', '', 9);
            $this->SetTextColor(...self::SOFT);
            $this->Cell($width, 5, self::latin($label), 0, 2);
            $this->SetFont('Helvetica', 'B', 15);
            $this->SetTextColor(...($warn ? self::RED : self::PINE));
            $this->Cell($width, 8, self::latin($value));
        }
        $this->SetXY(15, $y + 17);
    }

    public function note(string $text): void
    {
        $this->SetFont('Helvetica', '', 10);
        $this->SetTextColor(...self::SOFT);
        $this->MultiCell(0, 5, self::latin($text));
    }

    /**
     * A heading and a table. $columns is [[title, width in mm, 'L' or 'R'], ...].
     * Shows $empty instead of the table when there are no rows.
     */
    public function table(string $heading, array $columns, array $rows, string $empty): void
    {
        if ($this->GetY() > 245) $this->AddPage();
        $this->Ln(4);
        $this->SetFont('Helvetica', 'B', 13);
        $this->SetTextColor(...self::PINE);
        $this->Cell(0, 8, self::latin($heading), 0, 1);
        if (!$rows) {
            $this->note($empty);
            return;
        }
        $this->tableHead($columns);
        foreach ($rows as $row) {
            if ($this->GetY() > 270) {
                $this->AddPage();
                $this->tableHead($columns);
            }
            $this->SetFont('Helvetica', '', 10);
            $this->SetTextColor(22, 48, 42);
            foreach ($columns as $i => [, $width, $align]) $this->Cell($width, 7, $this->fit((string) $row[$i], $width - 2), 'B', 0, $align);
            $this->Ln();
        }
    }

    private function tableHead(array $columns): void
    {
        $this->SetDrawColor(217, 228, 223);
        $this->SetFont('Helvetica', 'B', 9);
        $this->SetTextColor(...self::SOFT);
        foreach ($columns as [$title, $width, $align]) $this->Cell($width, 7, self::latin($title), 'B', 0, $align);
        $this->Ln();
    }

    /** Shorten text that is wider than its column. */
    private function fit(string $value, float $width): string
    {
        $text = self::latin($value);
        if ($this->GetStringWidth($text) <= $width) return $text;
        while ($text !== '' && $this->GetStringWidth($text . '...') > $width) $text = substr($text, 0, -1);
        return $text . '...';
    }
}

/** The finished PDF file as bytes. $data comes from briefing_data(). */
function briefing_pdf(array $data): string
{
    $pdf = new BriefingPdf();
    $pdf->SetTitle('Daily briefing ' . $data['date']->format('Y-m-d'));
    $pdf->AliasNbPages();
    $pdf->SetMargins(15, 15);
    $pdf->SetAutoPageBreak(true, 18);
    $pdf->AddPage();
    $pdf->title('Daily briefing', $data['date']->format('l, j F Y') . ' - ' . SITE_NAME);

    $pdf->figures([
        ['Sales yesterday', money($data['yesterday']['amount']), false],
        ['Low or out of stock', (string) count($data['low']), count($data['low']) > 0],
        ['Expired on the shelf', (string) count($data['expired']), count($data['expired']) > 0],
        ['Expiring in ' . NEAR_EXPIRY_DAYS . ' days', (string) count($data['expiring']), false],
    ]);
    $change = $data['yesterday']['amount'] - $data['day_before']['amount'];
    $compare = $change == 0 ? 'the same as' : money(abs($change)) . ($change > 0 ? ' more than' : ' less than');
    $pdf->note('Yesterday had ' . $data['yesterday']['n'] . ' sales, ' . $compare . ' the day before. The last 7 full days came to '
        . money($data['week']['amount']) . ' from ' . $data['week']['n'] . ' sales.');

    $date = fn($d) => date('j M Y', strtotime($d));
    $pdf->table('Best sellers yesterday', [['Medicine', 110, 'L'], ['Quantity', 30, 'R'], ['Sales', 40, 'R']],
        array_map(fn($m) => [medicine_label($m), $m['qty'] . ' ' . $m['unit'], money($m['amount'])], $data['top']), 'No sales yesterday.');
    $batchColumns = [['Medicine', 90, 'L'], ['Batch', 30, 'L'], ['Expiry', 30, 'L'], ['Left', 30, 'R']];
    $batchRow = fn($b) => [medicine_label($b), $b['batch_no'], $date($b['expiry_date']), $b['qty_remaining'] . ' ' . $b['unit']];
    $pdf->table('Expired: remove from the shelf', $batchColumns, array_map($batchRow, $data['expired']), 'No expired stock on the shelf.');
    $pdf->table('Low stock: reorder', [['Medicine', 110, 'L'], ['On hand', 40, 'R'], ['Reorder at', 30, 'R']],
        array_map(fn($m) => [medicine_label($m), $m['stock'] == 0 ? 'Out of stock' : $m['stock'] . ' ' . $m['unit'], $m['reorder_level']], $data['low']),
        'All medicines are above their reorder level.');
    $pdf->table('Expiring within ' . NEAR_EXPIRY_DAYS . ' days: sell first', $batchColumns, array_map($batchRow, $data['expiring']), 'No batches are near expiry.');
    return $pdf->Output('S');
}
