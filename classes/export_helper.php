<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Export helper for analytics data.
 *
 * Supports CSV and Excel exports from any analytics page.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_leduconx;

defined('MOODLE_INTERNAL') || die();

class export_helper {

    /**
     * Export data as CSV download.
     *
     * @param string $filename  Filename without extension
     * @param array  $headers   Column headers
     * @param array  $rows      Array of row arrays
     */
    public static function export_csv(string $filename, array $headers, array $rows): void {
        global $CFG;

        $filename = clean_filename($filename) . '_' . date('Y-m-d') . '.csv';

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-cache, must-revalidate');
        header('Pragma: no-cache');

        $output = fopen('php://output', 'w');

        // BOM for Excel UTF-8 compatibility.
        fwrite($output, "\xEF\xBB\xBF");

        // Write headers.
        fputcsv($output, $headers);

        // Write data rows.
        foreach ($rows as $row) {
            // Strip HTML tags and decode entities.
            $cleanrow = array_map(function($cell) {
                $cell = strip_tags((string)$cell);
                $cell = html_entity_decode($cell, ENT_QUOTES, 'UTF-8');
                $cell = str_replace(["\r", "\n"], ' ', $cell);
                return trim($cell);
            }, $row);
            fputcsv($output, $cleanrow);
        }

        fclose($output);
        die();
    }

    /**
     * Export data as Excel download.
     *
     * Uses Moodle's built-in MoodleExcelWorkbook.
     *
     * @param string $filename  Filename without extension
     * @param string $sheetname Sheet name
     * @param array  $headers   Column headers
     * @param array  $rows      Array of row arrays
     */
    public static function export_excel(string $filename, string $sheetname, array $headers, array $rows): void {
        global $CFG;
        require_once($CFG->libdir . '/excellib.class.php');

        $filename = clean_filename($filename) . '_' . date('Y-m-d');

        $workbook = new \MoodleExcelWorkbook($filename);
        $sheet = $workbook->add_worksheet($sheetname);

        // Header format.
        $headerformat = $workbook->add_format([
            'bold'   => 1,
            'bg_color' => '#4472C4',
            'color'  => '#FFFFFF',
        ]);

        // Write headers.
        $col = 0;
        foreach ($headers as $header) {
            $sheet->write_string(0, $col, $header, $headerformat);
            $col++;
        }

        // Write data.
        $rownum = 1;
        foreach ($rows as $row) {
            $col = 0;
            foreach ($row as $cell) {
                $cell = strip_tags((string)$cell);
                $cell = html_entity_decode($cell, ENT_QUOTES, 'UTF-8');
                if (is_numeric($cell)) {
                    $sheet->write_number($rownum, $col, (float)$cell);
                } else {
                    $sheet->write_string($rownum, $col, $cell);
                }
                $col++;
            }
            $rownum++;
        }

        $workbook->close();
        die();
    }

    /**
     * Check if export was requested and handle it.
     *
     * Call this at the top of a page BEFORE any output.
     *
     * @param string $exportparam  The GET parameter name for export format
     * @return string|null  'csv' or 'excel' if export requested, null otherwise
     */
    public static function check_export(string $exportparam = 'export'): ?string {
        $format = optional_param($exportparam, '', PARAM_ALPHA);
        if ($format === 'csv' || $format === 'excel') {
            return $format;
        }
        return null;
    }

    /**
     * Render export buttons HTML.
     *
     * @param \moodle_url $baseurl  Current page URL
     * @param array       $extraparams  Extra params to preserve
     * @return string HTML
     */
    public static function render_export_buttons(\moodle_url $baseurl, array $extraparams = []): string {
        $csvurl = new \moodle_url($baseurl, array_merge($extraparams, ['export' => 'csv']));
        $excelurl = new \moodle_url($baseurl, array_merge($extraparams, ['export' => 'excel']));

        $html = '<div class="leduconx-export-buttons mb-3">';
        $html .= '<span class="text-muted mr-2">Export:</span>';
        $html .= '<a href="' . $csvurl->out(false) . '" class="btn btn-sm btn-outline-secondary mr-1">';
        $html .= '<i class="fa fa-file-text-o"></i> CSV</a>';
        $html .= '<a href="' . $excelurl->out(false) . '" class="btn btn-sm btn-outline-success">';
        $html .= '<i class="fa fa-file-excel-o"></i> Excel</a>';
        $html .= '</div>';

        return $html;
    }
}
