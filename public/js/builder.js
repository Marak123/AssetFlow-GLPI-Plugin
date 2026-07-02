/**
 * AssetFlow form builder — GLPI-rule-style inline editor.
 * External file (GLPI 11 CSP blocks inline JS). Uses jQuery (bundled) so the
 * AJAX-loaded value widgets initialise their select2 dropdowns.
 */
(function () {
    var $ = window.jQuery || null;
    var form = document.getElementById('af-builder-form');
    if (!form) { return; }

    var valueUrl = form.getAttribute('data-valueurl') || '';
    var formId   = form.getAttribute('data-formid') || '0';

    function newIdx() { return 'n' + Date.now() + Math.floor(Math.random() * 1000); }

    // Load the "value" widget for an action row (per field + mode).
    function loadValue(row) {
        var cell = row.querySelector('.af-value');
        if (!cell) { return; }
        var fieldSel = row.querySelector('.af-field');
        var modeSel  = row.querySelector('.af-mode');
        var maps = fieldSel ? fieldSel.value : '';
        var mode = modeSel ? modeSel.value : 'select';
        var val  = cell.getAttribute('data-value') || '';
        var idx  = row.getAttribute('data-idx');
        var url  = valueUrl + '?form_id=' + encodeURIComponent(formId)
            + '&maps_to=' + encodeURIComponent(maps)
            + '&mode='    + encodeURIComponent(mode)
            + '&idx='     + encodeURIComponent(idx)
            + '&value='   + encodeURIComponent(val);
        if ($) {
            $(cell).load(url); // jQuery.load runs the select2 init script
        } else {
            fetch(url, { credentials: 'same-origin' }).then(function (r) { return r.text(); })
                .then(function (h) { cell.innerHTML = h; });
        }
        cell.setAttribute('data-value', ''); // preset value only used on first load
    }

    function removeRow(row) {
        var idx = row.getAttribute('data-idx');
        var adv = form.querySelector('.af-adv-row[data-for="' + idx + '"]');
        if (adv) { adv.remove(); }
        row.remove();
    }

    function wireActionRow(row) {
        var fieldSel = row.querySelector('.af-field');
        var modeSel  = row.querySelector('.af-mode');
        if (fieldSel) { fieldSel.addEventListener('change', function () { loadValue(row); }); }
        if (modeSel)  { modeSel.addEventListener('change', function () { loadValue(row); }); }
        var del = row.querySelector('.af-del');
        if (del) { del.addEventListener('click', function () { removeRow(row); }); }
        var adv = row.querySelector('.af-adv-toggle');
        if (adv) {
            adv.addEventListener('click', function () {
                var idx = row.getAttribute('data-idx');
                var advRow = form.querySelector('.af-adv-row[data-for="' + idx + '"]');
                if (advRow) { advRow.style.display = (advRow.style.display === 'none' ? '' : 'none'); }
            });
        }
    }

    function wireSimpleRow(row) {
        var del = row.querySelector('.af-del');
        if (del) { del.addEventListener('click', function () { removeRow(row); }); }
        var adv = row.querySelector('.af-adv-toggle');
        if (adv) {
            adv.addEventListener('click', function () {
                var idx = row.getAttribute('data-idx');
                var advRow = form.querySelector('.af-adv-row[data-for="' + idx + '"]');
                if (advRow) { advRow.style.display = (advRow.style.display === 'none' ? '' : 'none'); }
            });
        }
    }
    function wireTargetRow(row) { wireSimpleRow(row); }
    function wireProtocolRow(row) { wireSimpleRow(row); }

    function appendFromTemplate(tplId, bodyId, wire, loadVal) {
        var tpl = document.getElementById(tplId);
        var body = document.getElementById(bodyId);
        if (!tpl || !body) { return; }
        var idx = newIdx();
        var holder = document.createElement('tbody');
        holder.innerHTML = tpl.innerHTML.replace(/__IDX__/g, idx);
        var added = [];
        while (holder.firstChild) {
            var node = holder.firstChild;
            body.appendChild(node);
            if (node.nodeType === 1) { added.push(node); }
        }
        var main = body.querySelector('[data-idx="' + idx + '"]');
        if (main) {
            wire(main);
            if (loadVal) { loadValue(main); }
        }
    }

    // Wire existing rows.
    form.querySelectorAll('.af-action-row').forEach(function (r) { wireActionRow(r); loadValue(r); });
    form.querySelectorAll('.af-target-row').forEach(function (r) { wireTargetRow(r); });
    form.querySelectorAll('.af-protocol-row').forEach(function (r) { wireProtocolRow(r); });

    var addA = document.getElementById('af-add-action');
    if (addA) { addA.addEventListener('click', function () { appendFromTemplate('af-action-template', 'af-actions-body', wireActionRow, true); }); }
    var addT = document.getElementById('af-add-target');
    if (addT) { addT.addEventListener('click', function () { appendFromTemplate('af-target-template', 'af-targets-body', wireTargetRow, false); }); }
    var addP = document.getElementById('af-add-protocol');
    if (addP) { addP.addEventListener('click', function () { appendFromTemplate('af-protocol-template', 'af-protocols-body', wireProtocolRow, false); }); }
})();
