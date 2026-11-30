/*
 * Subject tables reviewed before saving (Import Subjects, Edit Subjects):
 * select all, year-and-semester group headings, and notes on rows that
 * may be wrong, which go quiet once their field is changed.
 */
(function () {
    var selectAll = document.querySelector('[data-select-all]');

    /* Rows that may have been read wrong: a note goes quiet once its field is changed. */
    var summary = document.querySelector('[data-import-checks]');

    function refreshSummary() {
        if (!summary) {
            return;
        }

        var open = document.querySelectorAll('[data-note-for]:not(.is-resolved)').length;

        summary.querySelector('[data-checks-count]').textContent = open === 0
            ? 'All flagged rows have been looked at.'
            : open + ' row' + (open === 1 ? '' : 's') + ' ' + (summary.dataset.phrase || 'may have been read wrong') + '.';
        summary.classList.toggle('is-done', open === 0);
    }

    document.querySelectorAll('[data-note-for]').forEach(function (noteRow) {
        var index = noteRow.dataset.noteFor;
        var row = document.querySelector('[data-import-row="' + index + '"]');
        var link = document.querySelector('[data-check-link="' + index + '"]');

        function resolve(field) {
            noteRow.querySelectorAll('[data-note-field="' + field + '"]').forEach(function (item) { item.classList.add('is-resolved'); });
            row.querySelectorAll('[data-field="' + field + '"]').forEach(function (input) { input.classList.remove('import-input-flagged'); });

            if (!noteRow.querySelector('[data-note-field]:not(.is-resolved)')) {
                noteRow.classList.add('is-resolved');
                row.classList.remove('import-flagged');

                if (link) {
                    link.classList.add('is-resolved');
                }
            }

            refreshSummary();
        }

        row.querySelectorAll('[data-field]').forEach(function (input) {
            input.addEventListener('change', function () { resolve(input.dataset.field); });
        });

        // Unticking a row (it isn't a subject) settles it too.
        row.querySelector('[data-row-check]').addEventListener('change', function (event) {
            if (!event.target.checked) {
                ['code', 'title', 'year'].forEach(resolve);
            }
        });

        noteRow.querySelectorAll('[data-fix-find]').forEach(function (button) {
            button.addEventListener('click', function () {
                var title = row.querySelector('[data-field="title"]');

                title.value = title.value.split(button.dataset.fixFind).join(button.dataset.fixReplace).replace(/\s{2,}/g, ' ').replace(/^[\s\-–—]+/, '').trim();
                title.dispatchEvent(new Event('change'));
                button.remove();
            });
        });
    });

    /* Year-and-semester groups: the heading sets the year and semester of its rows. */
    document.addEventListener('change', function (event) {
        var select = event.target.closest('[data-group-field]');

        if (!select) {
            return;
        }

        var group = select.closest('[data-term-group]');

        group.querySelectorAll('[data-group-field]').forEach(function (both) { both.classList.remove('import-input-flagged'); });
        group.querySelectorAll('[data-term="' + select.dataset.groupField + '"]').forEach(function (input) {
            input.value = select.value;
            input.dispatchEvent(new Event('change'));
        });
    });

    /* Editing a program's subjects: new rows and new groups, copied from templates. */
    var table = document.querySelector('[data-subject-table]');
    var rowTemplate = document.querySelector('template[data-new-row]');
    var groupTemplate = document.querySelector('template[data-new-group]');

    function countRows(group) {
        var count = group.querySelectorAll('[data-import-row]').length;
        var label = group.querySelector('[data-group-count]');

        if (label) {
            label.textContent = count + ' subject' + (count === 1 ? '' : 's');
        }
    }

    function addRow(group) {
        var index = Number(table.dataset.nextIndex);
        var holder = document.createElement('tbody');

        table.dataset.nextIndex = index + 1;
        holder.innerHTML = rowTemplate.innerHTML.split('__INDEX__').join(String(index));

        var row = holder.querySelector('[data-import-row]');

        ['year_level', 'semester'].forEach(function (field) {
            row.querySelector('[data-term="' + field + '"]').value = group.querySelector('[data-group-field="' + field + '"]').value;
        });

        group.appendChild(row);
        countRows(group);
        row.querySelector('[data-field="code"]').focus();
    }

    if (table && rowTemplate) {
        document.addEventListener('click', function (event) {
            var button = event.target.closest('[data-add-row]');

            if (button) {
                addRow(button.closest('[data-term-group]'));
            }
        });
    }

    var addGroup = document.querySelector('[data-add-group]');

    if (table && groupTemplate && addGroup) {
        addGroup.addEventListener('click', function () {
            var group = groupTemplate.content.querySelector('[data-term-group]').cloneNode(true);

            table.querySelector('table').appendChild(group);
            addRow(group);
            group.querySelector('[data-group-field="year_level"]').focus();
        });
    }

    if (!selectAll) {
        return;
    }

    // Rows can be added, so the checkboxes are looked up each time.
    function rowChecks() {
        return document.querySelectorAll('[data-row-check]');
    }

    selectAll.addEventListener('change', function () {
        rowChecks().forEach(function (check) { check.checked = selectAll.checked; });
    });

    document.addEventListener('change', function (event) {
        if (event.target.matches('[data-row-check]')) {
            selectAll.checked = Array.prototype.every.call(rowChecks(), function (check) { return check.checked; });
        }
    });
})();
