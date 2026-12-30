/**
 * Optional per-tab session data (seba1rx/tabmanager), loaded by partials/head.html.twig only
 * when config tabmanager.enabled is on. Owned by this app.
 *
 * - Points the tabmanager client at the app's /tabs/* routes, which run inside the app session.
 * - When the server removed this tab's data (cleanup of an inactive tab; with websocket on the
 *   notice arrives at once), tells the user and offers a reload.
 * - When the session itself ended (a logout in another tab, an expired session), says so and
 *   offers to sign in again instead (/tabs/tab-status answers `authenticated`).
 */
window.TABMANAGER_NEW_TAB_URL = '/tabs/new-tab';
window.TABMANAGER_HEARTBEAT_URL = '/tabs/heartbeat';
window.TABMANAGER_TAB_CLOSE_URL = '/tabs/tab-close';
window.TABMANAGER_TAB_STATUS_URL = '/tabs/tab-status';

if (!window.EngeenTabsListening) {
    // the shell re-runs inline and new scripts on each rendered view: listen once per page
    window.EngeenTabsListening = true;
    const dialog = (title, text, button, callback) => Engeen.executeCommands({
        dialog: { warning: { icon: 'warning', title, text, buttons: { confirm: { text: button, callback } } } },
    }, ['dialog']);
    document.addEventListener('tabmanager:session-lost', async () => {
        document.documentElement.dataset.tabSessionLost = '1';
        // a logout in another tab (or an expired session) also leaves this tab without data:
        // that is not "inactive for too long"
        let authenticated = true;
        try {
            const res = await fetch(window.TABMANAGER_TAB_STATUS_URL, { headers: Engeen.tabHeaders(window.TABMANAGER_TAB_STATUS_URL) });
            authenticated = (await res.json()).authenticated !== false;
        } catch {
            // unknown: keep the tab message
        }
        if (!authenticated) {
            dialog('Your session ended', 'You signed out in another tab, or the session expired. Sign in again to continue.', 'Sign in', "location.href = '/login'");
            return;
        }
        dialog('This tab lost its data', 'It was inactive for too long and the server removed what it kept for this tab. Reload to continue.', 'Reload', 'location.reload()');
    });
}
