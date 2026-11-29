/**
 * PCD Admin — JS général (toutes les pages admin sauf éditeur)
 */
/* global PCD */
(function ($) {
    'use strict';

    $(document).ready(function () {
        initTemplatesList();
        initAssociations();
        initSettings();
        initOrderMetabox();
    });

    // ── Page Templates ────────────────────────────────────────────────────────
    function initTemplatesList() {
        // Supprimer un template
        $(document).on('click', '.ksgc-delete-template', function () {
            if (!confirm(KSGC.i18n.confirm_delete)) return;

            const $btn = $(this).prop('disabled', true);
            const id   = $btn.data('id');

            $.post(KSGC.ajax_url, {
                action: 'ksgc_delete_template',
                nonce:  KSGC.nonce,
                id:     id,
            }, function (resp) {
                if (resp.success) {
                    $btn.closest('tr').fadeOut(300, function () { $(this).remove(); });
                } else {
                    alert(resp.data.message || KSGC.i18n.error);
                    $btn.prop('disabled', false);
                }
            }).fail(function () {
                alert(KSGC.i18n.error);
                $btn.prop('disabled', false);
            });
        });
    }

    // ── Page Associations ─────────────────────────────────────────────────────
    function initAssociations() {
        if (!$('#ksgc-assoc-table').length) return;

        // Sélectionner tout / désélectionner tout
        $('#ksgc-check-all').on('change', function () {
            const checked = $(this).is(':checked');
            $('.ksgc-row-check:visible').prop('checked', checked);
        });

        $('#ksgc-bulk-deselect').on('click', function () {
            $('.ksgc-row-check').prop('checked', false);
            $('#ksgc-check-all').prop('checked', false);
        });

        // Appliquer template en masse
        $('#ksgc-bulk-apply').on('click', function () {
            const templateId = $('#ksgc-bulk-template').val();
            if (!templateId) { alert(KSGC.i18n.select_template); return; }

            $('.ksgc-row-check:checked').each(function () {
                const productId = $(this).data('product-id');
                $(`select.ksgc-template-select[data-product-id="${productId}"]`).val(templateId);
                updateRowStatus(productId, parseInt(templateId));
            });
        });

        // Filtre par catégorie
        $(document).on('click', '.ksgc-cat-pill', function () {
            $('.ksgc-cat-pill').removeClass('active');
            $(this).addClass('active');

            const cat = $(this).data('cat');
            if (cat === 'all') {
                $('.ksgc-product-row').show();
            } else {
                $('.ksgc-product-row').each(function () {
                    const cats = $(this).data('cats').toString().split(',');
                    $(this).toggle(cats.includes(String(cat)));
                });
            }
        });

        // Mise à jour du badge de statut quand on change le select
        $(document).on('change', '.ksgc-template-select', function () {
            const productId  = $(this).data('product-id');
            const templateId = parseInt($(this).val());
            updateRowStatus(productId, templateId);
        });

        // Sauvegarde
        $('#ksgc-save-associations').on('click', function () {
            const $btn = $(this).prop('disabled', true);
            $('#ksgc-assoc-status').text(KSGC.i18n.saving).removeClass('success error');

            const associations = {};
            $('.ksgc-template-select').each(function () {
                associations[$(this).data('product-id')] = $(this).val();
            });

            $.post(KSGC.ajax_url, {
                action:       'ksgc_save_associations',
                nonce:        KSGC.nonce,
                associations: associations,
            }, function (resp) {
                if (resp.success) {
                    $('#ksgc-assoc-status').text(KSGC.i18n.saved).addClass('success');
                } else {
                    $('#ksgc-assoc-status').text(resp.data.message || KSGC.i18n.error).addClass('error');
                }
            }).fail(function () {
                $('#ksgc-assoc-status').text(KSGC.i18n.error).addClass('error');
            }).always(function () {
                $btn.prop('disabled', false);
                setTimeout(() => $('#ksgc-assoc-status').text(''), 3000);
            });
        });

        function updateRowStatus(productId, templateId) {
            const $row  = $(`.ksgc-product-row[data-product-id="${productId}"]`);
            const $badge = $row.find('.ksgc-badge');
            if (templateId > 0) {
                $badge.attr('class', 'ksgc-badge ksgc-badge-green').text(KSGC.i18n.badge_active);
            } else {
                $badge.attr('class', 'ksgc-badge ksgc-badge-gray').text(KSGC.i18n.badge_standard);
            }
        }
    }

    // ── Page Réglages ─────────────────────────────────────────────────────────
    function initSettings() {
        if (!$('#ksgc-save-settings').length) return;

        $('#ksgc-save-settings').on('click', function () {
            const $btn        = $(this).prop('disabled', true);
            const langBefore  = KSGC.current_language || '';
            const langAfter   = $('#ksgc-plugin-language').val() || '';
            const langChanged = langBefore !== langAfter;

            $('#ksgc-settings-status').text(KSGC.i18n.saving).removeClass('success error');

            $.post(KSGC.ajax_url, {
                action:             'ksgc_save_settings',
                nonce:              KSGC.nonce,
                delete_after_days:  $('#ksgc-delete-after-days').val(),
                separate_email:     $('#ksgc-separate-email').is(':checked') ? 1 : 0,
                beneficiary_label:  $('#ksgc-beneficiary-label').val(),
                message_label:      $('#ksgc-message-label').val(),
                message_max_chars:  $('#ksgc-message-max-chars').val(),
                delivery_date_enabled: $('#ksgc-delivery-date-enabled').is(':checked') ? 1 : 0,
                delivery_date_label:   $('#ksgc-delivery-date-label').val(),
                expiry_from_delivery:  $('#ksgc-expiry-from-delivery').is(':checked') ? 1 : 0,
                plugin_language:    langAfter,
            }, function (resp) {
                if (resp.success) {
                    if (langChanged) {
                        // La langue nécessite un rechargement pour s'appliquer
                        $('#ksgc-settings-status').text(KSGC.i18n.saved_reloading).addClass('success');
                        setTimeout(() => location.reload(), 1200);
                    } else {
                        $('#ksgc-settings-status').text(KSGC.i18n.saved).addClass('success');
                        setTimeout(() => $('#ksgc-settings-status').text(''), 3000);
                        $btn.prop('disabled', false);
                    }
                } else {
                    $('#ksgc-settings-status').text(resp.data?.message || KSGC.i18n.error).addClass('error');
                    $btn.prop('disabled', false);
                    setTimeout(() => $('#ksgc-settings-status').text(''), 3000);
                }
            }).fail(function () {
                $('#ksgc-settings-status').text(KSGC.i18n.error).addClass('error');
                $btn.prop('disabled', false);
                setTimeout(() => $('#ksgc-settings-status').text(''), 3000);
            });
        });
    }

    // ── Métabox commande — Régénérer ──────────────────────────────────────────
    function initOrderMetabox() {
        $(document).on('click', '.ksgc-regen-btn', function () {
            const $btn    = $(this).prop('disabled', true).text(KSGC.i18n.generating);
            const orderId = $btn.data('order-id');
            const $status = $btn.siblings('.ksgc-regen-status');

            $.post(KSGC.ajax_url, {
                action:   'ksgc_regenerate_pdf',
                nonce:    KSGC.nonce,
                order_id: orderId,
            }, function (resp) {
                if (resp.success) {
                    $status.css('color', '#00a32a').text('✓ ' + resp.data.message);
                    setTimeout(() => location.reload(), 1500);
                } else {
                    $status.css('color', '#d63638').text('✗ ' + (resp.data.message || KSGC.i18n.error));
                    $btn.prop('disabled', false).text(KSGC.i18n.regen_btn);
                }
            }).fail(function () {
                $status.css('color', '#d63638').text(KSGC.i18n.error);
                $btn.prop('disabled', false).text(KSGC.i18n.regen_btn);
            });
        });
    }

})(jQuery);
