/**
 * PCD Public — compteur de caractères pour le champ message
 */
(function ($) {
    'use strict';

    $(document).ready(function () {
        // Compteur de caractères en temps réel
        $(document).on('input', '#ksgc_message', function () {
            const max     = parseInt($(this).attr('maxlength') || 150);
            const current = $(this).val().length;
            const $counter = $(this).siblings('.ksgc-char-counter');
            // Seul le nombre change : le libellé est déjà dans la langue du site.
            $counter.text($counter.text().trim().replace(/^\d+/, current));
            $counter.toggleClass('ksgc-over-limit', current >= max);
        });

        // Validation côté client avant ajout au panier
        $('form.cart').on('submit', function (e) {
            const $beneficiary = $('#ksgc_beneficiary');
            if ($beneficiary.length && $beneficiary.val().trim() === '') {
                e.preventDefault();
                $beneficiary.addClass('ksgc-field-error').focus();
                if (!$('#ksgc-bene-error').length) {
                    $beneficiary.after('<span id="ksgc-bene-error" class="ksgc-field-error-msg">Ce champ est requis.</span>');
                }
            } else {
                $beneficiary.removeClass('ksgc-field-error');
                $('#ksgc-bene-error').remove();
            }
        });

        // Retirer l'erreur à la saisie
        $(document).on('input', '#ksgc_beneficiary', function () {
            $(this).removeClass('ksgc-field-error');
            $('#ksgc-bene-error').remove();
        });
    });

})(jQuery);
