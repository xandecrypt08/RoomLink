/* Faculty page: search the members listed by college and unit, and jump to a unit. */
(function () {
    var page = document.querySelector('[data-faculty-page]');
    var search = page && page.querySelector('[data-faculty-search]');

    if (!search) {
        return;
    }

    var units = Array.prototype.slice.call(page.querySelectorAll('[data-faculty-unit]'));
    var colleges = page.querySelectorAll('[data-faculty-college]');
    var groups = page.querySelectorAll('[data-faculty-group]');
    var count = page.querySelector('[data-faculty-count]');
    var total = Number(count.dataset.total);
    var noResults = page.querySelector('[data-no-results]');
    var jump = page.querySelector('[data-faculty-unit-jump]');

    function shownUnits(test) {
        return units.some(function (unit) { return !unit.hidden && test(unit); });
    }

    // A unit whose name matches shows all its members; otherwise only the matching ones.
    function filter() {
        var text = search.value.trim().toLowerCase();
        var found = 0;

        units.forEach(function (unit) {
            var unitMatches = text === '' || unit.dataset.search.indexOf(text) !== -1;
            var matches = 0;

            unit.querySelectorAll('[data-faculty]').forEach(function (row) {
                row.hidden = !unitMatches && row.dataset.search.indexOf(text) === -1;

                if (!row.hidden) {
                    matches++;
                }
            });

            unit.hidden = !unitMatches && matches === 0;
            found += matches;
        });

        colleges.forEach(function (college) {
            college.hidden = !shownUnits(function (unit) { return unit.dataset.college === college.dataset.facultyCollege; });
        });

        groups.forEach(function (group) {
            group.hidden = !shownUnits(function (unit) {
                return unit.dataset.college === group.dataset.college && unit.dataset.group === group.dataset.facultyGroup;
            });
        });

        count.textContent = (text === '' ? '' : found + ' of ') + total + ' registered faculty member' + (total === 1 ? '' : 's');

        if (noResults) {
            noResults.hidden = text === '' || found > 0;
        }
    }

    search.addEventListener('input', filter);
    filter();

    // Scroll to a unit and point it out, e.g. after adding someone to it.
    function goTo(id) {
        var unit = units.filter(function (item) { return item.id === id; })[0];

        if (!unit) {
            return;
        }

        if (unit.hidden) {
            search.value = '';
            filter();
        }

        units.forEach(function (item) { item.classList.toggle('pointed-out', item === unit); });
        unit.scrollIntoView({ block: 'start' });
    }

    if (jump) {
        jump.addEventListener('change', function () {
            goTo(jump.value);
            jump.value = '';
        });
    }

    if (location.hash) {
        goTo(location.hash.slice(1));
    }
})();
