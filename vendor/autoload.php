<?php
/**
 * Autoloader PDF Gift Card — loaded only during PDF generation.
 * N'est PAS inclus au boot WordPress pour éviter tout conflit de classes.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$vendor = __DIR__;

// ── 1. tFPDF (FPDF avec polices TrueType Unicode, classe de base pour FPDI) ──
// Les polices de base (Helvetica, Times, Courier) sont dans tfpdf/font/ :
// la classe KSGC_Pdf y pointe elle-même, sans dépendre de FPDF_FONTPATH.
$tfpdf_file = $vendor . '/tfpdf/tfpdf.php';
if ( ! class_exists( 'tFPDF', false ) && file_exists( $tfpdf_file ) ) {
    require_once $tfpdf_file;
}
if ( ! class_exists( 'TTFontFile', false ) && file_exists( $vendor . '/tfpdf/font/unifont/ttfonts.php' ) ) {
    require_once $vendor . '/tfpdf/font/unifont/ttfonts.php';
}

// ── 2. FPDI, variante tFPDF (autoloader officiel + chargement immédiat) ──────
$fpdi_autoload = $vendor . '/setasign/fpdi/src/autoload.php';
if ( file_exists( $fpdi_autoload ) ) {
    require_once $fpdi_autoload;
    // Charger explicitement la classe pour que class_exists(..., false) soit fiable
    $fpdi_main = $vendor . '/setasign/fpdi/src/Tfpdf/Fpdi.php';
    if ( class_exists( 'tFPDF', false ) && ! class_exists( 'setasign\Fpdi\Tfpdf\Fpdi', false ) && file_exists( $fpdi_main ) ) {
        require_once $fpdi_main;
    }
}

// ── 3. chillerlan/php-qrcode et chillerlan/php-settings-container (PSR-4) ────
$chillerlan = [
    'chillerlan\\QRCode\\'   => $vendor . '/chillerlan/php-qrcode/src',
    'chillerlan\\Settings\\' => $vendor . '/chillerlan/php-settings-container/src',
];
if ( ! class_exists( 'chillerlan\\QRCode\\QRCode', false ) ) {
    spl_autoload_register( function ( string $class ) use ( $chillerlan ): void {
        foreach ( $chillerlan as $prefix => $dir ) {
            if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
                continue;
            }
            $relative = str_replace( '\\', DIRECTORY_SEPARATOR, substr( $class, strlen( $prefix ) ) );
            $file     = $dir . DIRECTORY_SEPARATOR . $relative . '.php';
            if ( file_exists( $file ) ) {
                require_once $file;
            }
            return;
        }
    } );
}
