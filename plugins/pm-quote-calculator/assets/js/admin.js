/**
 * PM Quote Calculator — admin pricing-rules editor.
 *
 * Wires the tier table: clone the <template> row when "+ Add tier" is clicked,
 * remove the row when the per-row "Remove" link is clicked, and renumber the
 * field-name array keys so the server sees a contiguous 0-based list.
 */
(function () {
    'use strict';

    var tbody = document.getElementById('pm-quote-tiers-body');
    var addBtn = document.getElementById('pm-quote-add-tier');
    var tpl = document.getElementById('pm-quote-tier-template');

    if (!tbody || !addBtn || !tpl) {
        return;
    }

    /**
     * Rewrite name="rules[tiers][N][field]" so N is the row's current index.
     * Lets us add and remove rows without holding a counter in JS.
     */
    function renumberRows() {
        var rows = tbody.querySelectorAll('.pm-quote-tier-row');
        rows.forEach(function (row, index) {
            row.querySelectorAll('input[name]').forEach(function (input) {
                input.name = input.name.replace(/rules\[tiers\]\[[^\]]*\]/, 'rules[tiers][' + index + ']');
            });
        });
    }

    function addRow() {
        var fragment = tpl.content.cloneNode(true);
        tbody.appendChild(fragment);
        renumberRows();
        var lastRow = tbody.querySelector('.pm-quote-tier-row:last-child');
        if (lastRow) {
            var firstInput = lastRow.querySelector('input');
            if (firstInput) {
                firstInput.focus();
            }
        }
    }

    function removeRow(row) {
        if (tbody.querySelectorAll('.pm-quote-tier-row').length <= 1) {
            window.alert('At least one tier row is required. Add another row before removing this one.');
            return;
        }
        row.parentNode.removeChild(row);
        renumberRows();
    }

    addBtn.addEventListener('click', function (event) {
        event.preventDefault();
        addRow();
    });

    tbody.addEventListener('click', function (event) {
        var target = event.target;
        if (target && target.classList && target.classList.contains('pm-quote-remove-tier')) {
            event.preventDefault();
            var row = target.closest('.pm-quote-tier-row');
            if (row) {
                removeRow(row);
            }
        }
    });
}());
