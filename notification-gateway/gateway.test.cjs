const assert = require('node:assert/strict');
const { spawn } = require('node:child_process');
const { once } = require('node:events');
const { existsSync, mkdtempSync, rmSync } = require('node:fs');
const { createConnection } = require('node:net');
const { tmpdir } = require('node:os');
const { join } = require('node:path');
const { test } = require('node:test');
const { setTimeout: delay } = require('node:timers/promises');

test('WA can reconnect after disconnect, and its QR and status stay scoped to debug', { timeout: 10000 }, async () => {
    const directory = mkdtempSync(join(tmpdir(), 'putu-wa-test-'));
    const child = spawn(process.execPath, ['-e', `
        const Module = require('node:module');
        const { EventEmitter } = require('node:events');
        const load = Module._load;
        let client;
        let launches = 0;
        const originalTimeout = global.setTimeout;
        global.setTimeout = (fn, ms, ...args) => originalTimeout(fn, ms === 10000 ? 30 : ms, ...args);
        class Client extends EventEmitter {
            constructor() {
                super();
                if (client?.pupBrowser.connected) throw new Error('Browser profile is still open');
                client = this;
                this.pupBrowser = { connected: true, async close() { this.connected = false; } };
            }
            async inject() {
                if (this.pupPage.url().endsWith('/login/')) throw new Error('Socket model unavailable');
                this.injected = true;
            }
            async initialize() {
                this.pupPage = { url: () => 'https://web.whatsapp.com/login/' };
                await this.inject();
                this.pupPage.url = () => 'https://web.whatsapp.com/';
                await this.inject();
                if (!this.injected) throw new Error('Missing post-login injection');
                this.pupPage = null;
                if (++launches === 1) {
                    this.info = { wid: { server: 'c.us', user: '628000000000' } };
                    this.emit('ready');
                } else {
                    this.emit('qr', 'fake-qr-for-testing');
                }
            }
            async destroy() { if (this.pupBrowser.isConnected?.()) await this.pupBrowser.close(); }
            async sendMessage(chat, body) { process.send({ chat, body }); }
        }
        const execFile = () => {};
        execFile[Symbol.for('nodejs.util.promisify.custom')] = (file, args) => {
            let complete;
            const reply = new Promise(resolve => { complete = resolve; });
            const stdout = new EventEmitter();
            reply.child = { stdout, stdin: { on() {}, write(header) {
                this.caption = JSON.parse(header);
                stdout.emit('data', 'REA');
                stdout.emit('data', 'DY\\n');
            }, end(text) {
                this.writableEnded = true;
                if (args[4] === 'image') {
                    complete({ stdout: 'READY\\n' + JSON.stringify({ caption: this.caption, bytes: text?.toString() ?? '' }) });
                    return;
                }
                complete({ stdout: JSON.stringify({ chat: args[2], id: args[3], text }) });
            } } };
            return reply;
        };
        Module._load = function (id, ...args) {
            if (id === 'node:child_process') return { execFile };
            return id === 'whatsapp-web.js' ? { Client, LocalAuth: class {} } : load.call(this, id, ...args);
        };
        process.on('message', action => {
            if (action === 'sync') {
                client.pupPage = null;
                client.emit('loading_screen', 99);
                const now = Date.now();
                Date.now = () => now + 90000;
                process.send('syncing');
            } else if (action === 'logout') {
                client.emit('disconnected', 'LOGOUT');
                const error = new Error("Attempted to use detached Frame 'fixture'.");
                error.stack += '\\n    at /test/whatsapp-web.js/src/Client.js:558:55';
                Promise.reject(error);
            } else if (action === 'navigate') {
                const error = new Error('Execution context was destroyed, most likely because of a navigation.');
                error.stack += '\\n    at /test/whatsapp-web.js/src/Client.js:558:36';
                Promise.reject(error);
                setImmediate(() => process.send('navigation-handled'));
            } else if (action === 'pai') {
                const message = { from: '123456@lid', fromMe: false, body: 'Besok ada tugas?', type: 'chat', id: { _serialized: 'fixture-id' } };
                client.emit('message', { ...message, from: '123456@g.us' });
                client.emit('message', { ...message, fromMe: true });
                client.emit('message', { ...message, type: 'image' });
                client.emit('message', message);
            } else if (action === 'photo') {
                const photo = { from: '123456@lid', type: 'image', hasMedia: true, body: 'STOP', id: { _serialized: 'photo-id' },
                    downloadMediaStream: async () => ({ stream: [Buffer.from('image'), Buffer.from(' bytes')] }) };
                client.emit('message', { ...photo, rawData: { isViewOnce: true } });
                client.emit('message', { ...photo, from: '123456@g.us' });
                client.emit('message', { ...photo, fromMe: true });
                client.emit('message', photo);
            } else if (action === 'slow-photo') {
                client.emit('message', { from: '123456@lid', type: 'image', hasMedia: true, body: '', id: { _serialized: 'slow' },
                    downloadMediaStream: () => new Promise(() => {}) });
            } else if (action === 'native-qr') {
                client.pupPage = { evaluate: async fn => {
                    if (!fn.toString().includes('triggerRefreshQR')) {
                        return fn.toString().includes('getAttribute') ? 'native-qr-test' : 'data:image/png;base64,ZmFrZQ==';
                    }
                    const holder = { dataset: { ref: 'old' } };
                    const document = { querySelector: () => ({ closest: () => holder }) };
                    const window = { require(name) {
                        if (name !== 'WAWebBackendEventBus') throw new Error('Unavailable on login route');
                        return { BackendEventBus: { triggerRefreshQR() { holder.dataset.ref = 'new'; } } };
                    } };
                    return require('node:vm').runInNewContext('(' + fn + ')()', {
                        window, document, location: { pathname: '/login/' }, setTimeout
                    });
                } };
                client.emit('authenticated');
                process.send('native-qr-ready');
            } else if (action === 'library-qr') {
                client.emit('qr', 'reconstructed-test');
                process.send('library-qr-ready');
            } else client.emit('disconnected');
        });
        require(${JSON.stringify(join(__dirname, 'gateway.cjs'))});
    `], {
        env: { ...process.env, PUTU_NOTIFICATION_DIR: directory },
        stdio: ['ignore', 'ignore', 'inherit', 'ipc'],
    });
    const request = action => new Promise((resolve, reject) => {
        const socket = createConnection(join(directory, 'gateway.sock'), () => socket.write(JSON.stringify({ action }) + '\n'));
        socket.setEncoding('utf8');
        let body = '';
        socket.on('data', part => { body += part; });
        socket.on('error', reject);
        socket.on('end', () => {
            try { resolve(JSON.parse(body)); } catch (error) { reject(error); }
        });
    });
    async function until(state) {
        for (let i = 0; i < 40; i++) {
            const result = await request('wa_debug').catch(() => null);
            if (result?.state === state) return result;
            await delay(50);
        }
        assert.fail('Gateway did not reach ' + state);
    }
    try {
        assert.equal((await until('disabled')).reconnect, true);
        assert.equal((await request('wa_reconnect')).code, 202);
        assert.ok(existsSync(join(directory, 'whatsapp.enabled')));
        assert.equal((await until('ready')).reconnect, false);
        assert.equal((await request('wa_debug')).sender, '628000000000');
        assert.equal((await request('wa_reconnect')).code, 409);
        const navigation = once(child, 'message');
        child.send('navigate');
        assert.equal((await navigation)[0], 'navigation-handled');
        assert.equal((await request('wa_debug')).state, 'ready');
        const replies = [];
        const record = message => replies.push(message);
        child.on('message', record);
        const pai = once(child, 'message');
        child.send('pai');
        assert.deepEqual((await pai)[0], {
            chat: '123456@lid',
            body: JSON.stringify({ chat: '123456@lid', id: 'fixture-id', text: 'Besok ada tugas?' }),
        });
        await delay(25);
        assert.equal(replies.length, 1, 'Group, outgoing, and missing media events must not get a bot reply.');
        const photo = once(child, 'message');
        child.send('photo');
        assert.deepEqual((await photo)[0], { chat: '123456@lid', body: JSON.stringify({ caption: 'STOP', bytes: 'image bytes' }) });
        await delay(25);
        child.off('message', record);
        assert.equal(replies.length, 2, 'Private incoming photo only, never view-once.');
        const slow = once(child, 'message');
        child.send('slow-photo');
        assert.deepEqual((await slow)[0], { chat: '123456@lid', body: JSON.stringify({ caption: '', bytes: '' }) });
        const key = (await request('status')).publicKey;
        assert.equal((await request('wa_refresh_qr')).code, 409);
        const nativeQr = once(child, 'message');
        child.send('native-qr');
        assert.equal((await nativeQr)[0], 'native-qr-ready');
        assert.match((await until('pairing')).image, /^data:image\/png;base64,/);
        assert.equal((await request('status')).image, undefined);
        const libraryQr = once(child, 'message');
        child.send('library-qr');
        assert.equal((await libraryQr)[0], 'library-qr-ready');
        assert.equal((await request('wa_debug')).image, 'data:image/png;base64,ZmFrZQ==');
        assert.equal((await request('qr')).qr, 'native-qr-test');
        assert.equal((await request('wa_refresh_qr')).code, 200);
        assert.equal((await request('wa_refresh_qr')).code, 429);
        const sync = once(child, 'message');
        child.send('sync');
        assert.equal((await sync)[0], 'syncing');
        const syncing = await until('starting');
        assert.equal(syncing.progress, 99);
        assert.equal(syncing.reconnect, false);
        assert.equal((await request('wa_reconnect')).code, 409);
        child.send('logout');
        assert.equal((await until('offline')).reconnect, true);
        const results = await Promise.all([request('wa_reconnect'), request('wa_reconnect')]);
        assert.deepEqual(results.map(result => result.code).sort(), [202, 409]);
        const pairing = await until('pairing');
        assert.match(pairing.image, /^data:image\/svg\+xml;base64,/);
        assert.equal(pairing.reconnect, false);
        assert.equal((await request('status')).publicKey, key);
        assert.equal((await request('status')).image, undefined);
        assert.equal((await request('qr')).qr, 'fake-qr-for-testing');
    } finally {
        if (child.exitCode === null && child.signalCode === null) {
            const closed = once(child, 'exit');
            child.kill();
            await closed;
        }
        rmSync(directory, { recursive: true, force: true });
    }
});
