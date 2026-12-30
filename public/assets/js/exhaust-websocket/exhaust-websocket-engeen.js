/**
 * Puente entre ExhaustWebsocket y engeen.js: un aviso del servidor puede mostrar un toast, escribir en la consola o
 * poner texto en un elemento de la página. Solo esas tres cosas (`toast`, `log`, `html`); `script`, `dialog`,
 * `echo`, `assignValue`, `includeScript` e `includeCss` nunca se ejecutan por aquí.
 *
 *   ExhaustWebsocket.bridgeEngeen(ws, { Engeen });
 *
 * El servidor publica `{ type: 'engeen', commands: { toast: { success: { title: 'Listo' } }, log: { info: { text: 'x' } },
 * html: { 'estado': 'texto' } } }` (en PHP, `ExhaustWebsocket\Engeen\Push`).
 *
 * Lo que llega por un canal no es de confianza, y `html` y `toast` de engeen.js interpretan HTML (un `onerror` en un
 * `<img>` ejecuta código). Por eso, por defecto, el puente trata los textos como **texto**: `html` usa `textContent` y
 * el título del toast se escapa. Con `trustHtml: true` pasan tal cual: solo si todo valor de usuario se escapó en PHP.
 *
 * No usa `Engeen.executeCommands`. Antes de exhaust 1.9.1 cerraba el diálogo abierto; desde entonces
 * `executeCommands(msg, allowed)` ya no lo cierra, pero pasa el HTML tal cual: el puente sigue siendo el camino
 * recomendado porque escapa los textos y valida cada comando.
 */
(function (root) {
    'use strict';

    const TOAST_TYPES = ['info', 'success', 'warning', 'error', 'question'];
    const LOG_TYPES = ['debug', 'info', 'warning', 'error'];
    const MAX_TEXT = 2000;
    const MAX_ENTRIES = 20;

    const isObject = (v) => v !== null && typeof v === 'object' && !Array.isArray(v);
    const escapeHtml = (text) => text.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const text = (v) => (typeof v === 'string' ? v.slice(0, MAX_TEXT) : null);
    const entries = (obj) => (isObject(obj) ? Object.entries(obj).slice(0, MAX_ENTRIES) : []);

    /**
     * @param {EventTarget} ws Cliente `ExhaustWebsocket` (emite `publication`).
     * @param {object} options
     * @param {object} options.Engeen El objeto `Engeen` de engeen.js (con su driver de diálogos registrado).
     * @param {boolean} [options.trustHtml=false] Deja pasar el HTML de `html` y de los títulos de toast sin escapar.
     * @param {(channel: string) => boolean} [options.accept] Filtra por canal; por defecto todos los de este cliente.
     * @param {string[]|null} [options.htmlTargets] Ids de elemento donde `html` puede escribir; por defecto ninguno (`null` = cualquiera, solo si la página lo necesita).
     * @param {Document} [options.document] Documento donde se escribe `html` (por defecto el global).
     * @returns {() => void} Función que desconecta el puente.
     */
    function bridgeEngeen(ws, options) {
        const { Engeen, trustHtml = false, accept = () => true, htmlTargets = [] } = options;
        const doc = options.document ?? root.document;
        if (!Engeen) throw new Error('bridgeEngeen needs the Engeen object');

        const rejected = (reason) => ws.dispatchEvent(new CustomEvent('engeen_rejected', { detail: { reason } }));

        const handler = (event) => {
            const { channel, data } = event.detail ?? {};
            if (!isObject(data) || data.type !== 'engeen' || !accept(channel)) return;
            if (!isObject(data.commands)) return rejected('commands_not_an_object');
            const ignored = Object.keys(data.commands).filter((name) => !['toast', 'log', 'html'].includes(name));
            if (ignored.length > 0) rejected(`commands_not_allowed: ${ignored.slice(0, 5).join(',')}`);

            for (const [id, content] of entries(data.commands.html)) {
                const value = text(content);
                const el = value === null || id.length > 200 || (htmlTargets && !htmlTargets.includes(id)) ? null : doc.getElementById(id);
                if (!el) { rejected('html_target_or_content_invalid'); continue; }
                if (trustHtml) el.innerHTML = value; else el.textContent = value;
            }
            for (const [type, conf] of entries(data.commands.toast)) {
                const title = isObject(conf) ? text(conf.title) : null;
                if (!TOAST_TYPES.includes(type) || title === null) { rejected('toast_invalid'); continue; }
                const duration = Number.isFinite(conf.duration) ? Math.min(Math.max(conf.duration, 1000), 10000) : 3000;
                try {
                    Engeen.popToast[type]({ title: trustHtml ? title : escapeHtml(title), duration });
                } catch {
                    rejected('toast_driver_failed');
                }
            }
            for (const [type, conf] of entries(data.commands.log)) {
                const line = isObject(conf) ? text(conf.text) : null;
                if (!LOG_TYPES.includes(type) || line === null || typeof Engeen.console?.[type] !== 'function') { rejected('log_invalid'); continue; }
                // engeen.js mete el texto en la cadena de formato de console.log: un `%c` del servidor la alteraría
                const safe = line.replace(/%/g, '%%');
                const details = text(conf.details);
                try {
                    details === null ? Engeen.console[type](safe) : Engeen.console[type](safe, details);
                } catch {
                    rejected('log_driver_failed');
                }
            }
        };

        ws.addEventListener('publication', handler);
        return () => ws.removeEventListener('publication', handler);
    }

    const target = root.ExhaustWebsocket ?? {};
    target.bridgeEngeen = bridgeEngeen;
    root.ExhaustWebsocket = root.ExhaustWebsocket ?? target;
    if (typeof module !== 'undefined' && module.exports) module.exports = bridgeEngeen;
})(typeof globalThis !== 'undefined' ? globalThis : window);
