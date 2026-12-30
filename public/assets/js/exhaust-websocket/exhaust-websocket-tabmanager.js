/**
 * Puente entre ExhaustWebsocket y el cliente de `seba1rx/tabmanager` (≥ 1.3).
 *
 *   ExhaustWebsocket.bridgeTabManager(ws, TabManagerClient);   // antes de ws.start()
 *
 * - Hace del websocket la fuente de vida de tabmanager (`TabManagerClient.useLiveness`): mientras está conectado, el
 *   latido HTTP se detiene (el servidor ya sabe que el tab vive porque Centrifugo renueva la conexión); al perder la
 *   conexión vuelve como respaldo, y en cada reconexión tabmanager comprueba si el tab conserva sus datos.
 * - El aviso `{type: 'tabmanager', event: 'session_lost'}` que el servidor publica en el canal de este tab cuando la
 *   limpieza de tabmanager borra sus datos (`Websocket::attachTabManager()` en PHP) se traduce a
 *   `TabManagerClient.sessionLost()`, que dispara `tabmanager:session-lost` en el momento.
 *
 * A `useLiveness` no se le pasa `ws` tal cual: en una caída pasajera centrifuge-js reintenta y `ws` emite `connecting`,
 * no `disconnected` (ese solo llega al cerrar del todo). El puente le entrega un adaptador que avisa `disconnected` en
 * cuanto se pierde una conexión que estaba abierta, y `connected` si el websocket ya estaba conectado.
 *
 * Si el servidor cierra porque la sesión terminó (logout, o login en otro dispositivo), el puente le quita a tabmanager
 * su fuente de vida en vez de avisar `disconnected`: en ese momento tabmanager no comprueba el tab contra la sesión de
 * invitado ni dispara una pérdida de sesión falsa. La retoma en la siguiente conexión. Dos límites:
 * - un tab oculto durante el cierre, al volver a estar visible, hace su comprobación de siempre (tabmanager) y puede
 *   disparar `tabmanager:session-lost`: la app debe distinguir una sesión terminada (p. ej. preguntando si sigue
 *   autenticada) de un tab limpiado;
 * - el aviso de que la sesión terminó es cosa de la app: escuche `disconnected` (motivo `logout` o
 *   `session_replaced`) o `unauthorized` en `ws`.
 *
 * Lo que llega por un canal no es de confianza: solo se acepta esa forma exacta (más el `_mid` del package) y solo por
 * el canal `tab:` de este mismo tab. Cualquier otra cosa se ignora y se avisa con el evento `tabmanager_rejected`.
 */
(function (root) {
    'use strict';

    const isObject = (v) => v !== null && typeof v === 'object' && !Array.isArray(v);
    /** Motivos con que el servidor cierra la conexión al terminar la sesión (`AccessService`). */
    const ENDED = ['logout', 'session_replaced'];

    /**
     * @param {EventTarget} ws Cliente `ExhaustWebsocket` (emite `publication`, `connected`, `connecting`...).
     * @param {object} TabManagerClient El objeto `TabManagerClient` de tabmanager (con `useLiveness` y `sessionLost`).
     * @returns {() => void} Función que desconecta el puente (y quita la fuente de vida de tabmanager).
     */
    function bridgeTabManager(ws, TabManagerClient) {
        if (typeof TabManagerClient?.useLiveness !== 'function' || typeof TabManagerClient?.sessionLost !== 'function') {
            throw new Error('bridgeTabManager needs TabManagerClient from seba1rx/tabmanager >= 1.3');
        }
        const rejected = (reason) => ws.dispatchEvent(new CustomEvent('tabmanager_rejected', { detail: { reason } }));

        const onPublication = (event) => {
            const { channel, data } = event.detail ?? {};
            if (!isObject(data) || data.type !== 'tabmanager') return;
            const keys = Object.keys(data).filter((key) => key !== '_mid');
            if (keys.length !== 2 || data.event !== 'session_lost') return rejected('message_not_allowed');
            // el canal propio termina en `.<id del tab>`: un aviso por tenant: o user: llegaría a todos los tabs
            const tab = ws.tabId;
            if (typeof channel !== 'string' || typeof tab !== 'string' || !channel.startsWith('tab:') || !channel.endsWith(`.${tab}`)) {
                return rejected('channel_not_allowed');
            }
            // la presencia y el aviso del servidor son por el id de tabmanager: con otro id no hablan del mismo tab
            if (TabManagerClient.tab?.id !== tab) return rejected('tab_mismatch');
            TabManagerClient.sessionLost();
        };

        // fuente de vida para tabmanager (C2): connected, disconnected, unavailable, available
        const liveness = new EventTarget();
        const forward = (type, detail = {}) => liveness.dispatchEvent(new CustomEvent(type, { detail }));
        let open = false;
        let attached = true;
        const release = () => {
            attached = false;
            if (TabManagerClient.liveness?.source === liveness) TabManagerClient.useLiveness(null);
        };
        const handlers = {
            publication: onPublication,
            connected: (e) => {
                open = true;
                // tras un cierre por fin de sesión, un `ws.start()` posterior (nuevo login sin recargar) la retoma
                if (!attached) { attached = true; TabManagerClient.useLiveness(liveness); }
                forward('connected', { reconnected: e.detail?.reconnected === true });
            },
            // centrifuge-js reintenta sin emitir `disconnected`: para tabmanager, perder la conexión es desconectarse
            connecting: () => { if (open) { open = false; forward('disconnected'); } },
            disconnected: (e) => {
                open = false;
                // la sesión terminó a propósito (logout, o el login en otro dispositivo): la app ya lo muestra a su
                // manera. Avisar a tabmanager haría que compruebe el tab contra la sesión nueva de invitado y
                // dispare una pérdida de sesión falsa.
                if (ENDED.includes(e.detail?.reason)) return release();
                forward('disconnected', e.detail ?? {});
            },
            unavailable: () => forward('unavailable'),
            available: () => forward('available'),
        };
        for (const [type, handler] of Object.entries(handlers)) ws.addEventListener(type, handler);
        TabManagerClient.useLiveness(liveness);
        if (ws.client?.state === 'connected') handlers.connected({ detail: { reconnected: false } });

        return () => {
            for (const [type, handler] of Object.entries(handlers)) ws.removeEventListener(type, handler);
            release();
        };
    }

    const target = root.ExhaustWebsocket ?? {};
    target.bridgeTabManager = bridgeTabManager;
    root.ExhaustWebsocket = root.ExhaustWebsocket ?? target;
    if (typeof module !== 'undefined' && module.exports) module.exports = bridgeTabManager;
})(typeof globalThis !== 'undefined' ? globalThis : window);
