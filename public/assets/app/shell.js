/**
 * Engeen SPA shell (owned by this app, not published from exhaust).
 *
 * Exhaust renders this shell (the landing) for every browser navigation to an
 * SPA route and never runs the controller for it, so protected content is never
 * sent to a plain navigation. The shell then asks for the real view with
 * fetch (X-Requested-With), which does run the route middlewares.
 *
 * engeen.js runs the commands, `echo` included: a whole HTML document (the login
 * form, the documentation, the start page) replaces the shell and its scripts run
 * once (Engeen.renderDocument, exhaust 1.4.0+). Links and Engeen.route() are full
 * navigations, so this runs at most once per page load.
 */
const EngeenShell = {
    /** Loads the view of the current URL, unless it is the shell itself ("/"). */
    boot: async () => {
        if (location.pathname === '/') return;

        const root = document.documentElement;
        root.style.visibility = 'hidden';   // no flash of the landing before the view
        try {
            let res;
            try {
                res = await fetch(location.pathname + location.search, {
                    headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' },
                    credentials: 'same-origin',
                });
            } catch (e) {
                return Engeen.request.onError(0, null);
            }
            if (res.status === 401) return Engeen.route('/login');   // not logged in

            let data = null;
            try { data = await res.json(); } catch (e) { /* not JSON */ }

            if (data !== null && typeof data.echo === 'string') {
                await Engeen.executeCommands(data);   // the document, then the rest of the commands
            } else if (Engeen.hasCommands(data)) {
                if (!await EngeenShell.loadLayoutFor(data)) return;
                await Engeen.executeCommands(data);
            } else {
                Engeen.request.onError(res.status, data);
            }
        } finally {
            root.style.visibility = '';
        }
    },

    /**
     * Fragment containers and the page that holds them. A view that answers
     * Commands::html('content_section', ...) (the profile) needs the start page
     * around it on a reload or a deep link. Add your own layouts here.
     */
    layouts: { content_section: '/start', engine_demo: '/documentation' },

    /**
     * Before a fragment is applied on a deep link: renders the layout that holds
     * its container when the shell lacks it. False when it could not (the layout
     * answered 401/an error, already handled).
     */
    loadLayoutFor: async (data) => {
        const missing = Object.keys(data.html ?? {}).filter((id) => !document.getElementById(id));
        const url = missing.map((id) => EngeenShell.layouts[id]).find(Boolean);
        if (!url) return true;

        let res;
        try {
            res = await fetch(url, { headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' }, credentials: 'same-origin' });
        } catch (e) {
            Engeen.request.onError(0, null);
            return false;
        }
        if (res.status === 401) { Engeen.route('/login'); return false; }
        let layout = null;
        try { layout = await res.json(); } catch (e) { /* not JSON */ }
        if (!res.ok || layout === null || typeof layout.echo !== 'string') {
            Engeen.request.onError(res.status, layout);
            return false;
        }
        await Engeen.renderDocument(layout.echo);
        return true;
    },
};
