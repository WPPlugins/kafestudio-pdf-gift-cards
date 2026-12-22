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

        // Lignes modifiées depuis le dernier enregistrement
        function changedSelects() {
            return $('.ksgc-template-select').filter(function () {
                return $(this).val() !== $(this).attr('data-saved');
            }).toArray();
        }

        // Changer de catégorie ou de page recharge l'écran : ne pas perdre la saisie
        $(window).on('beforeunload', function (e) {
            if (changedSelects().length) {
                e.preventDefault();
                return '';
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

            const done = function (text, type) {
                $('#ksgc-assoc-status').text(text).addClass(type);
                $btn.prop('disabled', false);
                setTimeout(() => $('#ksgc-assoc-status').text(''), 3000);
            };

            // Seules les lignes modifiées partent, par paquets : PHP ignore sans le
            // dire les variables au-delà de max_input_vars (1 000 par défaut).
            const changed = changedSelects();
            const sendNext = function () {
                const batch = changed.splice(0, 200);
                if (!batch.length) {
                    done(KSGC.i18n.saved, 'success');
                    return;
                }

                const associations = {};
                batch.forEach(function (select) {
                    associations[$(select).data('product-id')] = $(select).val();
                });

                $.post(KSGC.ajax_url, {
                    action:       'ksgc_save_associations',
                    nonce:        KSGC.nonce,
                    associations: associations,
                }, function (resp) {
                    if (!resp.success) {
                        done(resp.data.message || KSGC.i18n.error, 'error');
                        return;
                    }
                    batch.forEach(function (select) {
                        $(select).attr('data-saved', associations[$(select).data('product-id')]);
                    });
                    sendNext();
                }).fail(function () {
                    done(KSGC.i18n.error, 'error');
                });
            };
            sendNext();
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

        // Réglages ajoutés par l'action « ksgc_settings_cards » : champs portant data-ksgc-setting.
        function collectExtraSettings() {
            const extra = {};
            $('[data-ksgc-setting]').each(function () {
                const $f = $(this);
                extra[$f.data('ksgc-setting')] = $f.is(':checkbox') ? ($f.is(':checked') ? 1 : 0) : $f.val();
            });
            return extra;
        }

        $('#ksgc-save-settings').on('click', function () {
            const $btn        = $(this).prop('disabled', true);
            const $lang       = $('#ksgc-plugin-language');
            const langAfter   = $lang.val() || '';
            const langChanged = $lang.length > 0 && (KSGC.current_language || '') !== langAfter;

            $('#ksgc-settings-status').text(KSGC.i18n.saving).removeClass('success error');

            $.post(KSGC.ajax_url, {
                action:             'ksgc_save_settings',
                nonce:              KSGC.nonce,
                delete_after_days:  $('#ksgc-delete-after-days').val(),
                beneficiary_label:  $('#ksgc-beneficiary-label').val(),
                message_label:      $('#ksgc-message-label').val(),
                message_max_chars:  $('#ksgc-message-max-chars').val(),
                delivery_date_enabled: $('#ksgc-delivery-date-enabled').is(':checked') ? 1 : 0,
                delivery_date_label:   $('#ksgc-delivery-date-label').val(),
                expiry_from_delivery:  $('#ksgc-expiry-from-delivery').is(':checked') ? 1 : 0,
                voucher_prefix:        $('#ksgc-voucher-prefix').val(),
                create_coupons:        $('#ksgc-create-coupons').is(':checked') ? 1 : 0,
                plugin_language:    langAfter,
                extra:              collectExtraSettings(),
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
