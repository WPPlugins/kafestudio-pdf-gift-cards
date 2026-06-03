<?php
/**
 * Autoloader PDF Gift Card — loaded only during PDF generation.
 * N'est PAS inclus au boot WordPress pour éviter tout conflit de classes.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$vendor = __DIR__;

// ── 1. FPDF (classe de base pour FPDI) ────────────────────────────────────────
$fpdf_file = $vendor . '/fpdf/fpdf/fpdf.php';
if ( ! class_exists( 'FPDF', false ) && file_exists( $fpdf_file ) ) {
    // Les fichiers de polices sont dans le même dossier que fpdf.php
    // (pas dans un sous-dossier font/) — on corrige le chemin avant le chargement.
    if ( ! defined( 'FPDF_FONTPATH' ) ) {
        define( 'FPDF_FONTPATH', dirname( $fpdf_file ) . DIRECTORY_SEPARATOR );
    }
    require_once $fpdf_file;
}

// ── 2. FPDI (autoloader officiel + chargement immédiat de la classe principale) ──
$fpdi_autoload = $vendor . '/setasign/fpdi/src/autoload.php';
if ( file_exists( $fpdi_autoload ) ) {
    require_once $fpdi_autoload;
    // Charger explicitement Fpdi.php pour que class_exists(..., false) soit fiable
    $fpdi_main = $vendor . '/setasign/fpdi/src/Fpdi.php';
    if ( ! class_exists( 'setasign\Fpdi\Fpdi', false ) && file_exists( $fpdi_main ) ) {
        require_once $fpdi_main;
    }
}

// ── 3. chillerlan/php-qrcode (PSR-4 autoloader) ──────────────────────────────
$qr_src = $vendor . '/chillerlan/php-qrcode/src';
if ( ! class_exists( 'chillerlan\\QRCode\\QRCode', false ) && is_dir( $qr_src ) ) {
    spl_autoload_register( function ( string $class ) use ( $qr_src ): void {
        $prefix = 'chillerlan\\QRCode\\';
        if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
            return;
        }
        $relative = str_replace( '\\', DIRECTORY_SEPARATOR, substr( $class, strlen( $prefix ) ) );
        $file = $qr_src . DIRECTORY_SEPARATOR . $relative . '.php';
        if ( file_exists( $file ) ) {
            require_once $file;
        }
    } );
}
