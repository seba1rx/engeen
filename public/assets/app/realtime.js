/**
 * Optional real time of the start page (seba1rx/exhaust-websocket), loaded by
 * main/starter.html.twig only when config websocket.enabled is on. Owned by this app.
 *
 * Connects to Centrifugo with a single-use ticket from POST /websocket/ticket (CSRF token of the
 * page), shows the server's toasts through engeen.js (only `user:` channels, text never HTML)
 * and, with tabmanager on, hands it the connection: no HTTP heartbeat while connected, and the
 * notice of a removed tab arrives at once. Without Centrifugo the page works as usual: the
 * client retries in the background and #realtime_status says "offline".
 */
(() => {
    const url = document.currentScript?.dataset.url ?? '';
    if (url === '' || window.EngeenRealtime) return;

    const status = (text) => {
        const el = document.getElementById('realtime_status');
        if (el) el.textContent = text;
    };

    const tabs = typeof TabManagerClient !== 'undefined' ? TabManagerClient : null;
    const ws = new ExhaustWebsocket({
        url,
        ticketUrl: '/websocket/ticket',
        headers: () => ({ 'X-CSRF-Token': Engeen.csrfToken() ?? '', ...Engeen.tabHeaders() }),
    });
    window.EngeenRealtime = {
        ws,
        /**
         * Before the logout (the Logout link of the start page): leaves without telling tabmanager
         * the connection was lost, which would check the tab against the session being ended and
         * report this tab as lost.
         */
        stop: () => {
            if (tabs) tabs.useLiveness(null);
            ws.stop();
        },
    };

    ExhaustWebsocket.bridgeEngeen(ws, { Engeen, accept: (channel) => channel.startsWith('user:') });
    if (tabs && typeof ExhaustWebsocket.bridgeTabManager === 'function') {
        // before start(): tabmanager must see the first `connected`
        ExhaustWebsocket.bridgeTabManager(ws, tabs);
    }

    let connectedOnce = false;
    ws.addEventListener('connected', () => { connectedOnce = true; status('connected'); });
    // a lost connection: centrifuge-js retries in the background (`connecting`)
    ws.addEventListener('connecting', () => status(connectedOnce ? 'offline' : 'connecting'));
    // the server closed it because the session ended (logout in another tab, a login on another
    // browser): not a connection problem
    ws.addEventListener('disconnected', (e) => status(['logout', 'session_replaced'].includes(e.detail?.reason) ? 'signed out' : 'offline'));
    ws.addEventListener('unavailable', () => status('offline'));
    // 401/419 on the ticket: the session ended (logout, password change, another login); the
    // next request of the page shows it
    ws.addEventListener('unauthorized', () => status('signed out'));

    (tabs ? tabs.ready : Promise.resolve()).then(() => ws.start()).catch(() => status('offline'));
})();
