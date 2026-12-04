<?php
/**
 * Dependency-free exports — no PDF/Excel libraries required.
 * - CSV: native fputcsv, opens correctly in Excel/Sheets.
 * - Excel: an HTML table served with an .xls filename, which Excel opens natively.
 * - PDF: handled client-side via the browser's print dialog (see print.php / export.php view + window.print()).
 */
class ExportService
{
    public static function csv(array $rows, array $headers, string $filename): void
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, $headers);
        foreach ($rows as $row) {
            fputcsv($out, $row);
        }
        fclose($out);
        exit;
    }

    public static function excel(array $rows, array $headers, string $filename, string $title = ''): void
    {
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.xls"');
        echo '<html><head><meta charset="UTF-8"></head><body>';
        if ($title) echo '<h3>' . e($title) . '</h3>';
        echo '<table border="1"><tr>';
        foreach ($headers as $h) echo '<th>' . e($h) . '</th>';
        echo '</tr>';
        foreach ($rows as $row) {
            echo '<tr>';
            foreach ($row as $cell) echo '<td>' . e((string) $cell) . '</td>';
            echo '</tr>';
        }
        echo '</table></body></html>';
        exit;
    }
}
