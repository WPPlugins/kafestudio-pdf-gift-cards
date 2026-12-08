<?php
defined( 'ABSPATH' ) || exit;

use setasign\Fpdi\Tfpdf\Fpdi;

/**
 * Document PDF du plugin : FPDI sur tFPDF.
 *
 * Chargée par l'autoloader KSGC_ uniquement pendant la génération, une fois
 * vendor/autoload.php inclus (la classe parente vient de vendor/).
 *
 * Deux ajouts à FPDI :
 *  - les polices de base (Helvetica, Times, Courier) sont lues dans
 *    vendor/tfpdf/font/, quel que soit FPDF_FONTPATH défini par un autre plugin ;
 *  - une image PNG peut être insérée depuis la mémoire, sans fichier temporaire.
 */
class KSGC_Pdf extends Fpdi {

    public function __construct( $orientation = 'P', $unit = 'mm', $size = 'A4' ) {
        parent::__construct( $orientation, $unit, $size );
        $this->fontpath = KSGC_PLUGIN_DIR . 'vendor/tfpdf/font/';
    }

    /**
     * Insère une image PNG fournie sous forme de chaîne binaire.
     *
     * Le PNG est lu dans un flux php://memory : aucun fichier n'est écrit,
     * ni dans le dossier temporaire du système ni ailleurs.
     *
     * @param string $png  Contenu binaire du PNG.
     * @param string $key  Identifiant unique de l'image dans le document.
     */
    public function png_from_string( string $png, string $key, float $x, float $y, float $w = 0, float $h = 0 ): void {
        $key = 'ksgc-memory-' . $key . '.png';

        if ( ! isset( $this->images[ $key ] ) ) {
            // phpcs:disable WordPress.WP.AlternativeFunctions -- flux en mémoire (php://memory) : aucun fichier n'est lu ni écrit.
            $stream = fopen( 'php://memory', 'w+b' );
            fwrite( $stream, $png );
            rewind( $stream );
            try {
                $info = $this->_parsepngstream( $stream, $key );
            } finally {
                fclose( $stream );
            }
            // phpcs:enable WordPress.WP.AlternativeFunctions
            $info['i']             = count( $this->images ) + 1;
            $this->images[ $key ] = $info;
        }

        $this->Image( $key, $x, $y, $w, $h, 'png' );
    }
}
