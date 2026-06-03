/**
 * PCD Editor — Drag & Drop avec Fabric.js + PDF.js
 */
/* global fabric, pdfjsLib, PCD, KSGC_EDITOR */
(function ($) {
    'use strict';

    if (typeof KSGC_EDITOR === 'undefined') return;

    // ── Config PDF.js ──────────────────────────────────────────────────────────
    // workerSrc is set via wp_add_inline_script in class-ksgc-admin.php (local file)

    // ── État global ────────────────────────────────────────────────────────────
    const state = {
        fabricCanvas:    null,
        pdfDoc:          null,
        currentPage:     1,
        totalPages:      1,
        zoom:            1,
        pdfFileId:       KSGC_EDITOR.pdfFileId,
        pdfUrl:          KSGC_EDITOR.pdfUrl,
        fieldMappings:   KSGC_EDITOR.fieldMappings || {},
        selectedObject:  null,
        canvasW:         595,
        canvasH:         842,
        previewProductId: null,
    };

    // ── Init ──────────────────────────────────────────────────────────────────
    $(document).ready(function () {
        initCanvas();
        bindSidebar();
        bindToolbar();
        bindGlobalListeners();
        bindSaveButton();
        bindUploadButton();

        if (state.pdfUrl) loadPdf(state.pdfUrl);
    });

    // ── Fabric Canvas ─────────────────────────────────────────────────────────
    function initCanvas() {
        const el = document.getElementById('ksgc-fabric-canvas');
        if (!el) return;

        state.fabricCanvas = new fabric.Canvas('ksgc-fabric-canvas', {
            selection:              true,
            backgroundColor:        '#f9f9f9',
            preserveObjectStacking: true,
        });

        state.fabricCanvas.on('selection:created',  onObjectSelected);
        state.fabricCanvas.on('selection:updated',  onObjectSelected);
        state.fabricCanvas.on('selection:cleared',  onSelectionCleared);
        state.fabricCanvas.on('object:modified',    onObjectModified);
        state.fabricCanvas.on('object:scaling',     onObjectScaling);

        // Suppr / Backspace pour effacer le champ sélectionné
        $(document).on('keydown.pcdCanvas', function (e) {
            const tag = document.activeElement ? document.activeElement.tagName : '';
            if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;
            if (e.key === 'Delete' || e.key === 'Backspace') deleteSelectedField();
        });
    }

    function resizeCanvas(w, h) {
        if (!state.fabricCanvas) return;
        state.canvasW = w;
        state.canvasH = h;
        state.fabricCanvas.setWidth(w * state.zoom);
        state.fabricCanvas.setHeight(h * state.zoom);
        state.fabricCanvas.setZoom(state.zoom);
        state.fabricCanvas.renderAll();
    }

    // ── PDF.js ────────────────────────────────────────────────────────────────
    function loadPdf(url) {
        if (typeof pdfjsLib === 'undefined') { return; }

        pdfjsLib.getDocument(url).promise.then(function (pdf) {
            state.pdfDoc      = pdf;
            state.totalPages  = pdf.numPages;
            state.currentPage = 1;
            $('#ksgc-total-pages').text(pdf.numPages);
            $('#ksgc-page-nav').show();
            $('#ksgc-canvas-placeholder').hide();
            $('#ksgc-canvas-drop-zone').show();

            // Purger les mappings pour des pages qui n'existent plus dans ce PDF
            Object.keys(state.fieldMappings).forEach(function (k) {
                if (parseInt(k, 10) > pdf.numPages) delete state.fieldMappings[k];
            });
            updatePageBadges();
            renderPage(state.currentPage);
        }).catch(function (err) {
            console.error('PDF.js error:', err);
            $('#ksgc-canvas-placeholder').hide();
            $('#ksgc-canvas-drop-zone').show();
            resizeCanvas(595, 842);
            restoreFields(state.currentPage);
        });
    }

    function renderPage(pageNum) {
        if (!state.pdfDoc) return;
        state.pdfDoc.getPage(pageNum).then(function (page) {
            const scale     = 1.5;
            const viewport  = page.getViewport({ scale });
            const tmpCanvas = document.createElement('canvas');
            const ctx       = tmpCanvas.getContext('2d');
            tmpCanvas.width  = viewport.width;
            tmpCanvas.height = viewport.height;

            page.render({ canvasContext: ctx, viewport }).promise.then(function () {
                const imgData = tmpCanvas.toDataURL('image/jpeg', 0.85);
                resizeCanvas(viewport.width, viewport.height);

                state.fabricCanvas.setBackgroundImage(imgData, function () {
                    state.fabricCanvas.renderAll();
                    restoreFields(pageNum);
                }, { scaleX: 1, scaleY: 1, originX: 'left', originY: 'top' });

                $('#ksgc-cur-page').text(pageNum);
            });
        });
    }

    // ── Drag & Drop depuis le panneau ─────────────────────────────────────────
    function bindSidebar() {
        const dropZone = document.getElementById('ksgc-canvas-drop-zone');
        if (!dropZone) return;

        $(document).on('dragstart', '.ksgc-field-chip', function (e) {
            const chip = $(this);
            e.originalEvent.dataTransfer.setData('text/plain', JSON.stringify({
                key: chip.data('key'), type: chip.data('type'),
                label: chip.data('label'), icon: chip.data('icon'),
            }));
        });

        dropZone.addEventListener('dragover', function (e) {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'copy';
            $('#ksgc-drop-hint').addClass('active');
        });
        dropZone.addEventListener('dragleave', function () {
            $('#ksgc-drop-hint').removeClass('active');
        });
        dropZone.addEventListener('drop', function (e) {
            e.preventDefault();
            $('#ksgc-drop-hint').removeClass('active');
            let data;
            try { data = JSON.parse(e.dataTransfer.getData('text/plain')); } catch (err) { return; }
            if (isFieldPlaced(data.key)) { alert(KSGC.i18n.field_already_placed); return; }
            const rect = dropZone.getBoundingClientRect();
            addField(data, (e.clientX - rect.left) / state.zoom, (e.clientY - rect.top) / state.zoom);
            markChipAsPlaced(data.key, true);
        });
    }

    function isFieldPlaced(key) {
        return state.fabricCanvas.getObjects().some(o => o.pcdFieldKey === key);
    }
    function markChipAsPlaced(key, placed) {
        const chip = $(`.ksgc-field-chip[data-key="${key}"]`);
        chip.toggleClass('ksgc-chip-placed', placed).attr('draggable', placed ? 'false' : 'true');
    }

    // ── Création d'un champ Fabric (Group Rect + Label) ───────────────────────
    //
    //  Tous les types de champs utilisent le même conteneur Group(Rect, Text).
    //  • Le Rect matérialise la zone (= largeur/hauteur envoyées au générateur PDF).
    //  • Le Text est uniquement un label visuel non interactif.
    //  • Le redimensionnement Fabric modifie scaleX/scaleY du Group.
    //
    function addField(data, x, y, existingProps) {
        if (!state.fabricCanvas) return;

        const isText     = data.type === 'text';
        const defaultH   = isText ? 0.05 : 0.15;

        const props = Object.assign({
            font: 'helvetica', size: 14, color: '#1d2327',
            align: 'L', bold: false, italic: false, default_value: '',
            width: 0.35, height: defaultH,
        }, existingProps || {});

        const w = props.width  * state.canvasW;
        const h = props.height * state.canvasH;

        const bgRect = new fabric.Rect({
            width:           w,
            height:          h,
            fill:            isText ? 'rgba(34,113,177,0.10)' : 'rgba(34,113,177,0.06)',
            stroke:          '#2271b1',
            strokeWidth:     isText ? 1 : 2,
            strokeDashArray: isText ? [4, 3] : [6, 4],
            // pas de shadow/borders Fabric sur le Rect interne
            hasBorders:      false,
            hasControls:     false,
            selectable:      false,
            evented:         false,
        });

        const lbl = new fabric.Text(data.icon + '  ' + data.label, {
            fontSize:    12,
            fontFamily:  'Arial',
            fill:        '#2271b1',
            selectable:  false,
            evented:     false,
            hasBorders:  false,
            hasControls: false,
        });

        const group = new fabric.Group([bgRect, lbl], {
            left:               x,
            top:                y,
            originX:            'left',
            originY:            'top',
            borderColor:        '#2271b1',
            cornerColor:        '#2271b1',
            cornerSize:         8,
            cornerStyle:        'circle',
            transparentCorners: false,
            hasControls:        true,
            lockUniScaling:     false,
        });

        group.pcdFieldKey   = data.key;
        group.pcdFieldType  = data.type;
        group.pcdFieldLabel = data.label;
        group.pcdFieldIcon  = data.icon;
        group.pcdProps      = Object.assign({}, props);

        state.fabricCanvas.add(group);
        state.fabricCanvas.setActiveObject(group);
        state.fabricCanvas.renderAll();
    }

    // ── Sélection ─────────────────────────────────────────────────────────────
    function onObjectSelected(e) {
        const obj = e.selected ? e.selected[0] : state.fabricCanvas.getActiveObject();
        if (!obj || !obj.pcdFieldKey) return;
        state.selectedObject = obj;
        renderPropsPanel(obj);
    }

    function onSelectionCleared() {
        state.selectedObject = null;
        $('#ksgc-props-content').html(
            '<div class="ksgc-props-empty">' +
            KSGC.i18n.select_field +
            '</div>'
        );
    }

    /** Synchronise pcdProps.width/height après chaque move/scale/rotate. */
    function onObjectModified(e) {
        const obj = e.target;
        if (!obj || !obj.pcdFieldKey) return;
        syncDimsToProps(obj);
        updateDimPropsUI(obj);
    }

    /** Mise à jour live du panneau pendant le redimensionnement (drag coin). */
    function onObjectScaling(e) {
        const obj = e.target;
        if (!obj || !obj.pcdFieldKey) return;
        syncDimsToProps(obj);
        updateDimPropsUI(obj);
    }

    function syncDimsToProps(obj) {
        if (!obj.pcdProps) obj.pcdProps = {};
        obj.pcdProps.width  = (obj.width  * (obj.scaleX || 1)) / state.canvasW;
        obj.pcdProps.height = (obj.height * (obj.scaleY || 1)) / state.canvasH;
    }

    function updateDimPropsUI(obj) {
        if (!obj.pcdProps) return;
        $('[data-prop="width_pct"]').val(  Math.round((obj.pcdProps.width  || 0) * 100));
        $('[data-prop="height_pct"]').val( Math.round((obj.pcdProps.height || 0) * 100));
    }

    // ── Panneau propriétés ────────────────────────────────────────────────────
    function renderPropsPanel(obj) {
        const tmplId = obj.pcdFieldType === 'text' ? 'tmpl-ksgc-text-props' : 'tmpl-ksgc-image-props';
        const tmpl   = document.getElementById(tmplId);
        if (!tmpl) return;

        let html = tmpl.innerHTML
            .replace(/\{\{icon\}\}/g,  obj.pcdFieldIcon  || '')
            .replace(/\{\{label\}\}/g, obj.pcdFieldLabel || '');
        $('#ksgc-props-content').html(html);

        const p = obj.pcdProps || {};
        if (obj.pcdFieldType === 'text') {
            $('[data-prop="font"]').val(p.font || 'helvetica');
            $('[data-prop="size"]').val(p.size || 14);
            $('[data-prop="color"]').val(p.color || '#1d2327');
            $('[data-prop="default_value"]').val(p.default_value || '');
            $('[data-prop="align"][data-val="' + (p.align || 'L') + '"]').addClass('active');
            if (p.bold)   $('[data-prop="bold"]').addClass('active');
            if (p.italic) $('[data-prop="italic"]').addClass('active');
        }
        // Dimensions (commun text + image)
        $('[data-prop="width_pct"]').val(  Math.round((p.width  || 0.35) * 100));
        $('[data-prop="height_pct"]').val( Math.round((p.height || (obj.pcdFieldType === 'text' ? 0.05 : 0.15)) * 100));

        bindInlinePropsListeners(obj);
    }

    /**
     * Listeners sur le panneau de propriétés.
     *
     * Problème sans le namespace : chaque sélection d'un champ AJOUTE un nouveau
     * listener sur #ksgc-props-content. Tous les anciens listeners (avec leurs
     * closures sur les anciens objets) s'accumulent. Résultat : changer une prop
     * déclenchait les handlers de TOUS les champs précédemment sélectionnés.
     *
     * Fix : events namespaced ".pcdProps" + .off() avant chaque .on().
     */
    function bindInlinePropsListeners(obj) {
        const $panel = $('#ksgc-props-content');

        // Supprimer TOUS les anciens listeners de ce namespace avant d'en attacher
        $panel.off('.pcdProps');

        // ── Texte / couleur / taille (propriétés scalaires) ───────────────────
        $panel.on('change.pcdProps input.pcdProps', '[data-prop]', function () {
            const prop = $(this).data('prop');
            const val  = $(this).val();
            // Ignorer les props dimensionnelles gérées ci-dessous
            if (prop === 'width_pct' || prop === 'height_pct') return;
            if (!obj.pcdProps) obj.pcdProps = {};
            obj.pcdProps[prop] = (prop === 'size') ? parseInt(val, 10) : val;
        });

        // ── Largeur % → scaleX du groupe Fabric ───────────────────────────────
        $panel.on('change.pcdProps', '[data-prop="width_pct"]', function () {
            const w = parseInt($(this).val(), 10) / 100;
            if (!w || !obj.width) return;
            if (!obj.pcdProps) obj.pcdProps = {};
            obj.pcdProps.width = w;
            obj.set({ scaleX: (w * state.canvasW) / obj.width });
            state.fabricCanvas.renderAll();
        });

        // ── Hauteur % → scaleY du groupe Fabric ───────────────────────────────
        $panel.on('change.pcdProps', '[data-prop="height_pct"]', function () {
            const h = parseInt($(this).val(), 10) / 100;
            if (!h || !obj.height) return;
            if (!obj.pcdProps) obj.pcdProps = {};
            obj.pcdProps.height = h;
            obj.set({ scaleY: (h * state.canvasH) / obj.height });
            state.fabricCanvas.renderAll();
        });
    }

    /** Listeners délégués enregistrés UNE SEULE FOIS — utilisent state.selectedObject. */
    function bindGlobalListeners() {

        // Supprimer champ
        $(document).on('click', '.ksgc-delete-field-btn', function () {
            deleteSelectedField();
        });

        // Alignement
        $(document).on('click', '.ksgc-align-btn', function () {
            $('.ksgc-align-btn').removeClass('active');
            $(this).addClass('active');
            const obj = state.selectedObject;
            if (obj) { if (!obj.pcdProps) obj.pcdProps = {}; obj.pcdProps.align = $(this).data('val'); }
        });

        // Gras / Italique
        $(document).on('click', '.ksgc-toggle-btn', function () {
            $(this).toggleClass('active');
            const obj = state.selectedObject;
            if (obj) { if (!obj.pcdProps) obj.pcdProps = {}; obj.pcdProps[$(this).data('prop')] = $(this).hasClass('active'); }
        });
    }

    function deleteSelectedField() {
        const obj = state.selectedObject;
        if (!obj || !obj.pcdFieldKey) return;
        state.fabricCanvas.remove(obj);
        markChipAsPlaced(obj.pcdFieldKey, false);
        state.fabricCanvas.renderAll();
        state.selectedObject = null;
        onSelectionCleared();
    }

    // ── Toolbar (zoom, pages, aperçu) ─────────────────────────────────────────
    function bindToolbar() {
        $('#ksgc-zoom-in').on('click', function () { state.zoom = Math.min(state.zoom + 0.1, 2); updateZoom(); });
        $('#ksgc-zoom-out').on('click', function () { state.zoom = Math.max(state.zoom - 0.1, 0.3); updateZoom(); });
        $('#ksgc-zoom-reset').on('click', function () { state.zoom = 1; updateZoom(); });

        // Navigation — canvas vidé IMMÉDIATEMENT avant le rendu async de PDF.js
        // (évite la condition de course qui sauvegardait les champs de la page N
        //  sous la clé de la page N+1 si l'utilisateur naviguait rapidement)
        $('#ksgc-prev-page').on('click', function () {
            if (state.currentPage > 1) navigateToPage(state.currentPage - 1);
        });
        $('#ksgc-next-page').on('click', function () {
            if (state.currentPage < state.totalPages) navigateToPage(state.currentPage + 1);
        });

        // Effacer tous les champs de la page courante
        $(document).on('click', '#ksgc-clear-page-btn', clearCurrentPage);

        // ── Aperçu PDF → modal produit ────────────────────────────────────────
        $('#ksgc-preview-btn').on('click', function () {
            if (!state.pdfUrl) { alert(KSGC.i18n.no_pdf_loaded); return; }
            if (!KSGC_EDITOR.templateId) { alert(KSGC.i18n.save_before_preview); return; }
            openPreviewModal();
        });
    }

    /** Navigation sécurisée : vide le canvas AVANT le rendu async suivant. */
    function navigateToPage(targetPage) {
        saveCurrentPageFields();

        // Suppression synchrone des champs sur le canvas
        state.fabricCanvas.getObjects().filter(o => o.pcdFieldKey)
            .forEach(o => state.fabricCanvas.remove(o));
        $('.ksgc-field-chip').removeClass('ksgc-chip-placed').attr('draggable', 'true');
        state.fabricCanvas.renderAll();
        state.selectedObject = null;
        onSelectionCleared();

        state.currentPage = targetPage;
        updatePageBadges();
        renderPage(targetPage);
    }

    /** Supprime tous les champs de la page courante (canvas + mappings). */
    function clearCurrentPage() {
        const count = state.fabricCanvas.getObjects().filter(o => o.pcdFieldKey).length
                    + ((state.fieldMappings[String(state.currentPage)] || []).length);
        if (!count) { alert(KSGC.i18n.no_fields_to_clear); return; }
        if (!confirm(KSGC.i18n.confirm_clear_page.replace('%d', state.currentPage))) return;

        state.fabricCanvas.getObjects().filter(o => o.pcdFieldKey)
            .forEach(o => state.fabricCanvas.remove(o));
        $('.ksgc-field-chip').removeClass('ksgc-chip-placed').attr('draggable', 'true');
        state.fabricCanvas.renderAll();
        state.selectedObject = null;
        onSelectionCleared();

        delete state.fieldMappings[String(state.currentPage)];
        updatePageBadges();
    }

    /**
     * Met à jour les badges de la barre de navigation :
     * - Point orange sur les pages qui ont des champs
     * - Avertissement si des pages inattendues ont des champs
     */
    function updatePageBadges() {
        const pagesWithFields = Object.keys(state.fieldMappings)
            .filter(k => state.fieldMappings[k] && state.fieldMappings[k].length > 0)
            .map(Number).sort((a, b) => a - b);

        // Badge sur l'indicateur de page courante
        const curHasFields = (state.fieldMappings[String(state.currentPage)] || []).length > 0;
        $('#ksgc-page-fields-dot').toggle(curHasFields);

        // Avertissement pages parasites
        const otherPages = pagesWithFields.filter(p => p !== state.currentPage);
        if (otherPages.length > 0) {
            $('#ksgc-pages-warning')
                .show()
                .html('⚠ Champs sur d\'autres pages : ' + otherPages.join(', ') +
                      ' — <a href="#" id="ksgc-nav-to-dirty">Aller à la page ' + otherPages[0] + '</a>');
            $('#ksgc-nav-to-dirty').off('click').on('click', function (e) {
                e.preventDefault();
                navigateToPage(otherPages[0]);
            });
        } else {
            $('#ksgc-pages-warning').hide();
        }
    }

    function updateZoom() {
        if (!state.fabricCanvas) return;
        state.fabricCanvas.setZoom(state.zoom);
        state.fabricCanvas.setWidth(state.canvasW  * state.zoom);
        state.fabricCanvas.setHeight(state.canvasH * state.zoom);
        state.fabricCanvas.renderAll();
        $('#ksgc-zoom-label').text(Math.round(state.zoom * 100) + '%');
    }

    // ── Sérialisation / Désérialisation ───────────────────────────────────────

    function saveCurrentPageFields() {
        const pageKey = String(state.currentPage);
        const fields  = [];

        state.fabricCanvas.getObjects().filter(o => o.pcdFieldKey).forEach(function (obj) {
            // Toujours relire les dimensions depuis l'objet Fabric (post-resize)
            const actualW = (obj.width  * (obj.scaleX || 1)) / state.canvasW;
            const actualH = (obj.height * (obj.scaleY || 1)) / state.canvasH;

            const field = {
                field_key: obj.pcdFieldKey,
                type:      obj.pcdFieldType,
                left:      parseFloat(((obj.left || 0) / state.canvasW).toFixed(4)),
                top:       parseFloat(((obj.top  || 0) / state.canvasH).toFixed(4)),
                width:     parseFloat(actualW.toFixed(4)),
                height:    parseFloat(actualH.toFixed(4)),
            };

            const p = obj.pcdProps || {};
            if (obj.pcdFieldType === 'text') {
                field.font          = p.font          || 'helvetica';
                field.size          = p.size          || 14;
                field.color         = p.color         || '#1d2327';
                field.align         = p.align         || 'L';
                field.bold          = p.bold          || false;
                field.italic        = p.italic        || false;
                field.default_value = p.default_value || '';
            }

            fields.push(field);
        });

        state.fieldMappings[pageKey] = fields;
        updatePageBadges();
    }

    function restoreFields(pageNum) {
        if (!state.fabricCanvas) return;

        state.fabricCanvas.getObjects().filter(o => o.pcdFieldKey).forEach(o => state.fabricCanvas.remove(o));
        $('.ksgc-field-chip').removeClass('ksgc-chip-placed').attr('draggable', 'true');

        const fields = state.fieldMappings[String(pageNum)] || [];

        fields.forEach(function (field) {
            let label = field.field_key, icon = '📌';
            const allFields = [...(KSGC.fields.text || []), ...(KSGC.fields.image || [])];
            const found = allFields.find(f => f.key === field.field_key);
            if (found) { label = found.label; icon = found.icon; }

            addField(
                { key: field.field_key, type: field.type, label, icon },
                field.left * state.canvasW,
                field.top  * state.canvasH,
                field
            );
            markChipAsPlaced(field.field_key, true);
        });

        state.fabricCanvas.renderAll();
    }

    // ── Sauvegarde ─────────────────────────────────────────────────────────────
    function bindSaveButton() {
        $('#ksgc-save-btn').on('click', function () {
            saveCurrentPageFields();

            const name = $('#ksgc-template-name').val().trim();
            if (!name) { alert(KSGC.i18n.template_name_required); return; }

            const $btn = $(this).prop('disabled', true).text('...');
            $('#ksgc-save-status').text(KSGC.i18n.saving).removeClass('success error');

            $.post(KSGC.ajax_url, {
                action:         'ksgc_save_template',
                nonce:          KSGC.nonce,
                id:             KSGC_EDITOR.templateId,
                name,
                pdf_file_id:    state.pdfFileId,
                expiry_months:  $('#ksgc-expiry-months').val(),
                trigger_status: $('#ksgc-trigger-status').val(),
                field_mappings: JSON.stringify(state.fieldMappings),
            }, function (resp) {
                if (resp.success) {
                    KSGC_EDITOR.templateId = resp.data.id;
                    $('#ksgc-template-id').val(resp.data.id);
                    $('#ksgc-save-status').text(KSGC.i18n.saved).addClass('success');
                    if (history.pushState) {
                        const url = new URL(window.location.href);
                        url.searchParams.set('id', resp.data.id);
                        history.pushState({}, '', url.toString());
                    }
                } else {
                    $('#ksgc-save-status').text((resp.data && resp.data.message) || KSGC.i18n.error).addClass('error');
                }
            }).fail(function () {
                $('#ksgc-save-status').text(KSGC.i18n.error).addClass('error');
            }).always(function () {
                $btn.prop('disabled', false).text('💾 Enregistrer');
                setTimeout(() => $('#ksgc-save-status').text(''), 3000);
            });
        });
    }

    // ── Upload PDF ─────────────────────────────────────────────────────────────
    function bindUploadButton() {
        let mediaUploader;
        function openMedia() {
            if (mediaUploader) { mediaUploader.open(); return; }
            mediaUploader = wp.media({
                title: KSGC.i18n.media_title,
                button: { text: KSGC.i18n.media_button },
                library: { type: 'application/pdf' },
                multiple: false,
            });
            mediaUploader.on('select', function () {
                const att = mediaUploader.state().get('selection').first().toJSON();
                state.pdfFileId = att.id; state.pdfUrl = att.url;
                KSGC_EDITOR.pdfFileId = att.id; KSGC_EDITOR.pdfUrl = att.url;
                $('#ksgc-pdf-file-id').val(att.id);
                state.fieldMappings = {}; state.currentPage = 1;
                loadPdf(att.url);
                const name = att.filename || att.url.split('/').pop();
                const $ex = $('.ksgc-current-pdf');
                if ($ex.length) { $ex.find('a').attr('href', att.url).text('📄 ' + name); }
                else { $('#ksgc-upload-btn').after('<div class="ksgc-current-pdf"><a href="' + att.url + '" target="_blank">📄 ' + name + '</a></div>'); }
                $('#ksgc-upload-btn, #ksgc-upload-btn-center').text('📎 Changer le PDF');
            });
            mediaUploader.open();
        }
        $(document).on('click', '#ksgc-upload-btn, #ksgc-upload-btn-center', openMedia);
    }

    // ── Modal Aperçu PDF ──────────────────────────────────────────────────────
    let previewSearchTimer = null;

    function openPreviewModal() {
        state.previewProductId = null;
        $('#ksgc-gen-preview-btn').prop('disabled', true);
        $('#ksgc-preview-result').hide();
        $('#ksgc-preview-status').text('');
        $('#ksgc-product-search').val('');
        $('#ksgc-preview-modal').fadeIn(150);
        loadProducts('');
    }

    function closePreviewModal() {
        $('#ksgc-preview-modal').fadeOut(150);
    }

    function loadProducts(search) {
        $('#ksgc-product-list').html('<p class="ksgc-loading">Chargement…</p>');
        $.post(KSGC.ajax_url, {
            action: 'ksgc_get_products',
            nonce:  KSGC.nonce,
            search,
        }, function (resp) {
            if (!resp.success || !resp.data.length) {
                $('#ksgc-product-list').html('<p class="ksgc-loading">Aucun produit trouvé.</p>');
                return;
            }
            let html = '';
            resp.data.forEach(function (p) {
                const thumb = p.thumb
                    ? '<img class="ksgc-product-thumb" src="' + p.thumb + '" alt="">'
                    : '<div class="ksgc-product-no-thumb">🛍</div>';
                html += '<div class="ksgc-product-item" data-id="' + p.id + '">' +
                    thumb +
                    '<div class="ksgc-product-name">' + escHtml(p.name) + '</div>' +
                    '<div class="ksgc-product-price">' + p.price + '</div>' +
                    '</div>';
            });
            $('#ksgc-product-list').html(html);
        }).fail(function () {
            $('#ksgc-product-list').html('<p class="ksgc-loading">Erreur de chargement.</p>');
        });
    }

    function generatePreview() {
        if (!state.previewProductId) return;
        saveCurrentPageFields(); // utiliser l'état courant (non-sauvegardé)

        const $btn = $('#ksgc-gen-preview-btn').prop('disabled', true).text('⏳ Génération…');
        $('#ksgc-preview-status').text('').removeClass('error');
        $('#ksgc-preview-result').hide();

        $.post(KSGC.ajax_url, {
            action:         'ksgc_generate_preview',
            nonce:          KSGC.nonce,
            template_id:    KSGC_EDITOR.templateId,
            product_id:     state.previewProductId,
            field_mappings: JSON.stringify(state.fieldMappings),
        }, function (resp) {
            if (resp.success && resp.data.pdf_base64) {
                // Convertir le base64 en Blob, puis ouvrir dans un nouvel onglet.
                // Aucun fichier temporaire exposé sur le serveur.
                try {
                    const binary = atob(resp.data.pdf_base64);
                    const bytes  = new Uint8Array(binary.length);
                    for (let i = 0; i < binary.length; i++) {
                        bytes[i] = binary.charCodeAt(i);
                    }
                    const blob    = new Blob([bytes], { type: 'application/pdf' });
                    const blobUrl = URL.createObjectURL(blob);

                    $('#ksgc-preview-link').attr('href', blobUrl);
                    $('#ksgc-preview-result').show();
                    window.open(blobUrl, '_blank');
                } catch (e) {
                    $('#ksgc-preview-status').text('⚠ ' + KSGC.i18n.pdf_open_error).addClass('error');
                }
            } else {
                const msg = (resp.data && resp.data.message) || KSGC.i18n.generation_error;
                $('#ksgc-preview-status').text('⚠ ' + msg).addClass('error');
            }
        }).fail(function () {
            $('#ksgc-preview-status').text('⚠ Erreur serveur.').addClass('error');
        }).always(function () {
            $btn.prop('disabled', false).text('🔍 Générer l\'aperçu');
        });
    }

    // Délégation d'événements modal
    $(document).on('click', '.ksgc-modal-close, .ksgc-modal-overlay', closePreviewModal);

    $(document).on('click', '.ksgc-product-item', function () {
        $('.ksgc-product-item').removeClass('selected');
        $(this).addClass('selected');
        state.previewProductId = parseInt($(this).data('id'), 10);
        $('#ksgc-gen-preview-btn').prop('disabled', false);
        $('#ksgc-preview-result').hide();
        $('#ksgc-preview-status').text('');
    });

    $(document).on('click', '#ksgc-gen-preview-btn', generatePreview);

    $(document).on('input', '#ksgc-product-search', function () {
        clearTimeout(previewSearchTimer);
        const q = $(this).val().trim();
        previewSearchTimer = setTimeout(() => loadProducts(q), 300);
    });

    // Fermer avec Échap
    $(document).on('keydown.pcdModal', function (e) {
        if (e.key === 'Escape') closePreviewModal();
    });

    // ── Helper ────────────────────────────────────────────────────────────────
    function escHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

})(jQuery);
