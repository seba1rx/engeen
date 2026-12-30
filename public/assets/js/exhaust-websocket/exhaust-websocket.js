/**
 * Cliente de ExhaustWebsocket sobre centrifuge-js.
 *
 *   const ws = new ExhaustWebsocket({
 *       url: 'wss://ejemplo.com:8443/connection/websocket',
 *       ticketUrl: '/websocket/ticket',
 *       headers: () => ({ 'X-CSRF-Token': token }),
 *       methods: { 'tab.state': () => ({ visible: !document.hidden }) },   // lista cerrada de lo que PHP puede llamar
 *   });
 *   ws.addEventListener('publication', (e) => console.log(e.detail.data));
 *   ws.addEventListener('unavailable', () => { / * el websocket no responde: queda tabmanager * / });
 *   await ws.start();
 *
 * Reglas que cumple:
 * - Pide un ticket nuevo en cada intento de conexión: PHP decide de nuevo en cada reconexión.
 * - 401 y 419 al pedir el ticket son definitivos (sesión terminada o reemplazada): no reintenta. 5xx y fallos de red
 *   sí reintentan.
 * - La entrega es «al menos una vez»: descarta un mensaje repetido por su `_mid`.
 * - Solo ejecuta los métodos de `methods`; nunca evalúa lo que llega del servidor.
 * - Tras reconectar, llama a `options.recover` (la app pide su estado por HTTP). Los avisos que lleguen mientras tanto se
 *   retienen y se entregan después del estado, para que uno viejo no pise a uno nuevo. Reintenta si falla.
 * - Avisa `unavailable` tras varios fallos seguidos y `available` al conectar, sin oscilar con un fallo aislado.
 */
(function (root) {
    'use strict';

    const FINAL_CODES = [401, 419];
    const SEEN_LIMIT = 500;

    class ExhaustWebsocket extends EventTarget {
        /**
         * @param {object} options
         * @param {string} options.url Url del websocket (`wss://.../connection/websocket`).
         * @param {string} options.ticketUrl Ruta POST que entrega `{ticket}`.
         * @param {() => object} [options.headers] Cabeceras para pedir el ticket (CSRF, X-TabManager-TabId).
         * @param {object} [options.methods] Métodos que PHP puede llamar: nombre => función(params).
         * @param {string|(() => Promise<string>|string)} [options.tabId] Id del tab; por defecto el de tabmanager o uno propio.
         * @param {(() => Promise<any>)} [options.recover] Pide el estado actual por HTTP; se llama tras cada reconexión.
         * @param {number} [options.recoverRetries=3] Reintentos de `recover` si falla.
         * @param {number} [options.recoverRetryMs=500] Espera base entre reintentos (crece por intento).
         * @param {number} [options.unavailableAfter=3] Fallos seguidos antes de avisar `unavailable`.
         * @param {Function} [options.Centrifuge] Clase de centrifuge-js (por defecto la global).
         * @param {typeof fetch} [options.fetch] fetch inyectable.
         */
        constructor(options) {
            super();
            this.options = { unavailableAfter: 3, methods: {}, headers: () => ({}), ...options };
            this.client = null;
            this.tabId = null;
            this.available = true;
            this.stopped = false;
            this._failures = 0;
            this._connectedOnce = false;
            this._seen = new Set();
            this._recoverGen = 0;
            this._held = null;
        }

        /** @returns {string} Id del dispositivo: el navegador (localStorage). */
        static deviceId(storage = root.localStorage) {
            let id = storage.getItem('exhaust-websocket-device');
            if (!id) {
                id = root.crypto.randomUUID();
                storage.setItem('exhaust-websocket-device', id);
            }
            return id;
        }

        /** @returns {Promise<string>} El id del tab: el de tabmanager si está, si no uno propio por sessionStorage. */
        async resolveTabId() {
            const given = this.options.tabId;
            if (typeof given === 'function') return given();
            if (typeof given === 'string') return given;
            // tabmanager lo declara con `const` en el ámbito global: no queda en `window`, hay que nombrarlo
            const manager = (typeof TabManagerClient !== 'undefined' ? TabManagerClient : undefined) ?? root.TabManagerClient;
            if (manager?.ready) {
                await manager.ready;
                if (manager.tab?.id) return manager.tab.id;
            }
            return this._ownTabId();
        }

        /** Al duplicar un tab se copia sessionStorage: se pregunta a los demás si el id está en uso. */
        async _ownTabId() {
            const bus = new root.BroadcastChannel('exhaust-websocket-tabs');
            let id = root.sessionStorage.getItem('exhaust-websocket-tab') ?? root.crypto.randomUUID();
            const taken = await new Promise((resolve) => {
                bus.onmessage = (e) => e.data?.type === 'taken' && e.data.id === id && resolve(true);
                bus.postMessage({ type: 'who', id });
                setTimeout(() => resolve(false), 150);
            });
            if (taken) id = root.crypto.randomUUID();
            root.sessionStorage.setItem('exhaust-websocket-tab', id);
            bus.onmessage = (e) => e.data.type === 'who' && e.data.id === id && bus.postMessage({ type: 'taken', id });
            return id;
        }

        /** Conecta (o reconecta tras `stop()`). */
        async start() {
            this.stopped = false;
            this.client?.disconnect();
            this.tabId ??= await this.resolveTabId();
            const Centrifuge = this.options.Centrifuge ?? root.Centrifuge;
            const client = new Centrifuge(this.options.url, {
                getData: () => this._ticket(),
                minReconnectDelay: this.options.minReconnectDelay ?? 200,
                maxReconnectDelay: this.options.maxReconnectDelay ?? 5000,
            });
            this.client = client;
            client.on('connected', (ctx) => {
                this._failures = 0;
                const recovered = this._connectedOnce;
                this._connectedOnce = true;
                this._setAvailable(true);
                this._emit('connected', { client: ctx.client, reconnected: recovered });
                // tras una reconexión se pudo perder algo: la app recupera su estado por HTTP
                if (recovered) {
                    this._emit('recover', {});
                    this._recover();
                }
            });
            client.on('connecting', () => this._emit('connecting', {}));
            client.on('disconnected', (ctx) => {
                this._emit('disconnected', { code: ctx.code, reason: ctx.reason });
            });
            client.on('error', () => {
                // un ticket fallido ya se contó en `_ticket`; centrifuge-js además emite `error` por el mismo intento
                if (this._ticketFailed) this._ticketFailed = false;
                else this._fail();
            });
            client.on('publication', (ctx) => this._publication(ctx));
            client.connect();
        }

        /** Corta la conexión y no reintenta. */
        stop() {
            this.stopped = true;
            this._recoverGen++;
            this._held = null;
            this.client?.disconnect();
        }

        /** Pide un ticket; `getData` de centrifuge-js lo llama en cada intento. */
        async _ticket() {
            const doFetch = this.options.fetch ?? root.fetch.bind(root);
            let res;
            try {
                res = await doFetch(this.options.ticketUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', ...this.options.headers() },
                    body: JSON.stringify({ tab: this.tabId }),
                });
            } catch (error) {
                this._ticketFailed = true;
                this._fail();
                throw error;
            }
            if (FINAL_CODES.includes(res.status)) {
                this.stopped = true;
                this.client.disconnect();
                this._emit('unauthorized', { status: res.status });
                throw new Error('unauthorized');
            }
            if (!res.ok) {
                this._ticketFailed = true;
                this._fail();
                throw new Error(`ticket ${res.status}`);
            }
            return { ticket: (await res.json()).ticket };
        }

        /** Pide el estado a la app; solo la última reconexión cuenta y los avisos recibidos mientras tanto esperan. */
        async _recover() {
            if (typeof this.options.recover !== 'function') return;
            const gen = ++this._recoverGen;
            // una reconexión que llega a mitad de otra recuperación hereda lo ya retenido: nada se pierde
            this._held ??= [];
            const retries = this.options.recoverRetries ?? 3;
            const wait = this.options.recoverRetryMs ?? 500;
            let state;
            let ok = false;
            for (let attempt = 0; attempt <= retries && !ok; attempt++) {
                if (attempt > 0) await new Promise((resolve) => setTimeout(resolve, wait * attempt));
                if (gen !== this._recoverGen || this.stopped) return;
                try {
                    state = await this.options.recover();
                    ok = true;
                } catch (error) {
                    if (gen !== this._recoverGen) return;
                    if (FINAL_CODES.includes(error?.status)) {
                        this.stopped = true;
                        this.client.disconnect();
                        this._held = null;
                        this._emit('unauthorized', { status: error.status });
                        return;
                    }
                }
            }
            if (gen !== this._recoverGen) return;
            const held = this._held;
            this._held = null;
            this._emit(ok ? 'recovered' : 'recover_failed', ok ? { state } : {});
            for (const message of held) this._emit('publication', message);
        }

        _fail() {
            if (this.stopped) return;
            this._failures += 1;
            if (this._failures >= this.options.unavailableAfter) this._setAvailable(false);
        }

        _setAvailable(value) {
            if (this.available === value) return;
            this.available = value;
            this._emit(value ? 'available' : 'unavailable', {});
        }

        async _publication({ channel, data }) {
            if (data && typeof data === 'object' && data._mid) {
                if (this._seen.has(data._mid)) return;
                this._seen.add(data._mid);
                if (this._seen.size > SEEN_LIMIT) this._seen.delete(this._seen.values().next().value);
            }
            // las llamadas solo valen por el canal del propio tab: una publicada en tenant: o user: llegaría a todos los tabs
            const isCall = data?.type === 'call' && typeof channel === 'string' && channel.startsWith('tab:');
            if (this._held && !isCall) {
                this._held.push({ channel, data });
                return;
            }
            this._emit('publication', { channel, data });
            if (!isCall) return;
            const methods = this.options.methods;
            const method = Object.hasOwn(methods, data.method) ? methods[data.method] : null;
            let result;
            try {
                result = method ? await method(data.params ?? {}) : { error: 'unknown_method' };
            } catch {
                result = { error: 'method_failed' };
            }
            try {
                await this.client.rpc('call.reply', { id: data.id, result });
            } catch {
                // la llamada venció o ya la contestó otra conexión: nada que hacer
            }
        }

        _emit(type, detail) {
            this.dispatchEvent(new CustomEvent(type, { detail }));
        }
    }

    root.ExhaustWebsocket = ExhaustWebsocket;
    if (typeof module !== 'undefined' && module.exports) module.exports = ExhaustWebsocket;
})(typeof globalThis !== 'undefined' ? globalThis : window);
