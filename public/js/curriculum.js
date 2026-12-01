/* Curriculum page: the subject list by program, and remembering which colleges are open. */
(function () {
    var page = document.querySelector('[data-curriculum-page]');

    if (!page) {
        return;
    }

    /* Subjects */

    var search = page.querySelector('[data-subject-search]');
    var program = page.querySelector('[data-subject-program]');
    var groups = Array.prototype.slice.call(page.querySelectorAll('[data-subject-group]'));
    var count = page.querySelector('[data-subject-count]');
    var noResults = page.querySelector('[data-no-results]');

    // A shared subject is listed under each of its programs but counted once.
    function countSubjects(rows) {
        var ids = {};

        rows.forEach(function (row) { ids[row.dataset.subject] = true; });

        return Object.keys(ids).length;
    }

    function filter() {
        var text = search.value.trim().toLowerCase();

        page.classList.toggle('is-searching', text !== '');
        var all = [];
        var shown = [];

        groups.forEach(function (group) {
            var matches = 0;

            group.querySelectorAll('[data-subject]').forEach(function (row) {
                row.hidden = row.dataset.search.indexOf(text) === -1;
                all.push(row);

                if (!row.hidden) {
                    shown.push(row);
                    matches++;
                }
            });

            group.hidden = text !== '' && matches === 0;

            // A year and semester heading shows only while a subject under it does.
            var heading = null;
            var headingHasSubjects = false;

            Array.prototype.forEach.call(group.rows, function (row) {
                if (row.hasAttribute('data-term-heading')) {
                    if (heading) {
                        heading.hidden = !headingHasSubjects;
                    }

                    heading = row;
                    headingHasSubjects = false;
                } else if (row.hasAttribute('data-subject') && !row.hidden) {
                    headingHasSubjects = true;
                }
            });

            if (heading) {
                heading.hidden = !headingHasSubjects;
            }
        });

        var total = countSubjects(all);
        var found = countSubjects(shown);

        count.textContent = (found === total ? '' : found + ' of ') + total + ' subject' + (total === 1 ? '' : 's');

        if (noResults) {
            noResults.hidden = text === '' || found > 0;
        }
    }

    search.addEventListener('input', filter);
    filter();

    // Scroll the full list to a program and point it out.
    function goTo(id) {
        var group = groups.filter(function (item) { return item.id === id; })[0];

        if (!group) {
            return;
        }

        search.value = '';
        filter();
        groups.forEach(function (item) { item.classList.toggle('pointed-out', item === group); });
        group.scrollIntoView({ block: 'start' });
    }

    if (program) {
        program.addEventListener('change', function () {
            goTo(program.value);
            program.value = '';
        });
    }

    page.querySelectorAll('[data-show-program]').forEach(function (button) {
        button.addEventListener('click', function () { goTo(button.dataset.showProgram); });
    });

    window.addEventListener('hashchange', function () { goTo(location.hash.slice(1)); });

    // Clicking the program already in the address sends no hashchange.
    document.addEventListener('click', function (event) {
        var link = event.target.closest('a[href*="#program-"]');

        if (link && link.hash === location.hash && link.pathname === location.pathname) {
            goTo(link.hash.slice(1));
        }
    });

    /* Year and semester lists fold open and shut; which are open is kept after saving. */

    var storeKey = 'roomlink-open-terms';
    var openTerms = [];

    try {
        openTerms = JSON.parse(sessionStorage.getItem(storeKey)) || [];
    } catch (error) { /* storage is off; the lists start shut */ }

    function termKey(heading) {
        return heading.closest('[data-subject-group]').id + '|' + heading.querySelector('[data-term-toggle]').textContent.replace(/\s+/g, ' ').trim();
    }

    function setOpen(heading, isOpen) {
        heading.querySelector('[data-term-toggle]').setAttribute('aria-expanded', isOpen ? 'true' : 'false');

        for (var row = heading.nextElementSibling; row && !row.hasAttribute('data-term-heading'); row = row.nextElementSibling) {
            row.classList.toggle('is-folded', !isOpen);
        }
    }

    function remember() {
        try {
            sessionStorage.setItem(storeKey, JSON.stringify(
                Array.prototype.filter.call(page.querySelectorAll('[data-term-heading]'), function (heading) {
                    return heading.querySelector('[data-term-toggle]').getAttribute('aria-expanded') === 'true';
                }).map(termKey)
            ));
        } catch (error) { /* storage is off */ }
    }

    page.querySelectorAll('[data-term-heading]').forEach(function (heading) {
        setOpen(heading, openTerms.indexOf(termKey(heading)) !== -1);

        heading.querySelector('[data-term-toggle]').addEventListener('click', function () {
            setOpen(heading, this.getAttribute('aria-expanded') !== 'true');
            remember();
        });
    });

    page.querySelectorAll('[data-fold-all]').forEach(function (button) {
        button.addEventListener('click', function () {
            page.querySelectorAll('[data-term-heading]').forEach(function (heading) {
                setOpen(heading, button.dataset.foldAll === 'open');
            });
            remember();
        });
    });

    // Once the colleges above are opened or closed, the list is where it stays.
    var subjects = document.getElementById('subjects');

    goTo(location.hash ? location.hash.slice(1) : (subjects.dataset.goTo || ''));

    /* Reading a scan takes a while; show it and prevent a second upload. */

    var upload = page.querySelector('[data-dialog="import"]');

    upload.querySelector('form').addEventListener('submit', function () {
        var button = upload.querySelector('[data-dialog-submit]');

        button.disabled = true;
        button.textContent = 'Reading the document…';
    });
})();
