/*
 * Saving reloads the page, which would start at the top. Remember where the
 * page was when a form is sent and come back there when the same page loads,
 * so the admin can carry on where they were.
 */
(function () {
    var key = 'roomlink-place';

    function read() {
        try {
            return JSON.parse(sessionStorage.getItem(key));
        } catch (error) {
            return null;
        }
    }

    document.addEventListener('submit', function (event) {
        // Searches and filters (GET) show a different list; start that at the top.
        if (event.defaultPrevented || (event.target.method || '').toLowerCase() !== 'post') {
            return;
        }

        try {
            sessionStorage.setItem(key, JSON.stringify({ path: location.pathname, y: window.scrollY, at: Date.now() }));
        } catch (error) { /* storage is off; the page starts at the top */ }
    });

    var place = read();

    try {
        sessionStorage.removeItem(key);
    } catch (error) { /* storage is off */ }

    // Only the page the form was on, and only right after sending it.
    if (!place || place.path !== location.pathname || Date.now() - place.at > 60000) {
        return;
    }

    if ('scrollRestoration' in history) {
        history.scrollRestoration = 'manual';
    }

    // After the page's own scripts have opened sections and pop-ups.
    window.addEventListener('load', function () {
        requestAnimationFrame(function () {
            window.scrollTo(0, Math.min(place.y, document.documentElement.scrollHeight - window.innerHeight));
        });
    });
})();
