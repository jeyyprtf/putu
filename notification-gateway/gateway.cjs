const { execFile } = require('node:child_process');
const { ECDH } = require('node:crypto');
const { chmodSync, existsSync, lstatSync, mkdirSync, readFileSync, unlinkSync, writeFileSync } = require('node:fs');
const { createConnection, createServer } = require('node:net');
const { homedir } = require('node:os');
const { join } = require('node:path');
const { promisify } = require('node:util');
const webPush = require('web-push');

process.umask(0o077);
const stateDir = process.env.PUTU_NOTIFICATION_DIR || join(homedir(), '.config/putu/notifications');
mkdirSync(stateDir, { recursive: true, mode: 0o700 });
chmodSync(stateDir, 0o700);
const socketPath = join(stateDir, 'gateway.sock');

if (process.argv.includes('--show-qr')) {
    if (!process.stdout.isTTY) {
        console.error('Buka terminal lokal untuk melihat QR WhatsApp.');
        process.exit(1);
    }
    let lastQr;
    const pollQr = () => {
        const socket = createConnection(socketPath, () => socket.write('{"action":"qr"}\n'));
        let response = '';
        socket.on('data', chunk => { response += chunk; });
        socket.on('end', () => {
            const { qr, sender } = JSON.parse(response);
            if (sender) {
                console.log('WhatsApp sudah terhubung.');
                return;
            }
            if (qr && qr !== lastQr) {
                lastQr = qr;
                console.clear();
                console.log('WhatsApp → Perangkat tertaut → Tautkan perangkat');
                require('qrcode-terminal').generate(qr, { small: true });
            }
            setTimeout(pollQr, 2000);
        });
        socket.on('error', () => { console.error('Gateway PUTU belum berjalan.'); process.exitCode = 1; });
    };
    pollQr();
    return;
}
const keyFile = join(stateDir, 'vapid.json');
try {
    writeFileSync(keyFile, JSON.stringify(webPush.generateVAPIDKeys()), { flag: 'wx', mode: 0o600 });
} catch (error) {
    if (error.code !== 'EEXIST') throw error;
}
const keys = JSON.parse(readFileSync(keyFile, 'utf8'));
webPush.setVapidDetails(process.env.PUTU_VAPID_SUBJECT || 'mailto:notifications@putu.local', keys.publicKey, keys.privateKey);

const runPhp = promisify(execFile);
const chatId = /^\d{5,30}@(c\.us|lid)$/;
// whatsapp-web.js re-injects on navigation; the old frame can reject outside initialize().
process.on('unhandledRejection', error => {
    const navigating = error?.message === 'Execution context was destroyed, most likely because of a navigation.';
    // After LOGOUT the library may still evaluate the page we just closed.
    const closedAfterDisconnect = waState === 'offline' && error?.message?.startsWith?.('Attempted to use detached Frame ');
    if ((navigating || closedAfterDisconnect) && error?.stack?.includes('/whatsapp-web.js/src/Client.js:')) {
        console.warn('Halaman WhatsApp sedang berpindah. Gateway tetap berjalan.');
        return;
    }
    throw error;
});

let whatsapp;
let sender = '';
let qrCode;
let waState = 'disabled';
let waStartedAt = 0;
let syncProgress = null;
let reconnecting = false;
const whatsappFlag = join(stateDir, 'whatsapp.enabled');
let whatsappEnabled = process.argv.includes('--whatsapp') || existsSync(whatsappFlag);
// whatsapp-web.js 1.34 checks isConnected(), removed in Puppeteer 25.
// Release the LocalAuth profile before the next browser starts, without logging out.
async function closeWhatsApp(client) {
    if (!client) return;
    const browser = client.pupBrowser;
    try {
        await client.destroy();
    } finally {
        if (browser?.connected) await browser.close();
    }
}

function startWhatsApp() {
    if (!whatsappEnabled) return;
    const { Client, LocalAuth } = require('whatsapp-web.js');
    sender = '';
    qrCode = undefined;
    waState = 'starting';
    waStartedAt = Date.now();
    syncProgress = null;
    // 1.34.8 waits for WAWebSocketModel even on the standalone login page,
    // where it is unavailable. The library calls inject again on main-frame navigation.
    class PutuClient extends Client {
        async inject() {
            if (new URL(this.pupPage.url()).pathname.startsWith('/login')) {
                this._injectAbort?.abort();
                return;
            }
            return super.inject();
        }
    }
    const client = new PutuClient({
        authStrategy: new LocalAuth({ dataPath: join(stateDir, 'whatsapp') }),
        authTimeoutMs: 180000,
        userAgent: false,
        webVersionCache: { type: 'none' },
        puppeteer: { headless: true, executablePath: process.env.PUTU_CHROME || '/usr/bin/google-chrome', handleSIGTERM: false },
    });
    whatsapp = client;
    let watchingPage = false;
    const watchPageErrors = () => {
        if (watchingPage || typeof client.pupPage?.on !== 'function') return;
        watchingPage = true;
        client.pupPage.on('pageerror', error => {
            if (whatsapp !== client) return;
            const message = String(error?.message || error).replace(/\s+/g, ' ').slice(0, 200);
            console.error(`Kesalahan halaman WhatsApp: ${message}`);
        });
    };
    client.on('qr', qr => {
        if (whatsapp !== client) return;
        watchPageErrors();
        sender = '';
        qrCode = qr;
        syncProgress = null;
        waState = 'pairing';
        console.log('QR WhatsApp siap. Buka terminal lokal dengan --show-qr.');
    });
    client.on('loading_screen', percent => {
        if (whatsapp !== client || sender) return;
        qrCode = undefined;
        waState = 'starting';
        waStartedAt = Date.now();
        syncProgress = Number.isFinite(Number(percent)) ? Math.max(0, Math.min(100, Math.round(Number(percent)))) : 0;
        console.log(`WhatsApp memuat sesi (${percent}%).`);
    });
    client.on('ready', () => {
        if (whatsapp !== client) return;
        qrCode = undefined;
        const wid = client.info?.wid;
        sender = wid?.server === 'c.us' && /^\d{8,15}$/.test(wid.user) ? wid.user : '';
        waState = sender ? 'ready' : 'offline';
        console.log(sender ? 'WhatsApp siap.' : 'Nomor pengirim WhatsApp tidak bisa dibaca.');
    });
    client.on('authenticated', () => {
        if (whatsapp !== client) return;
        watchPageErrors();
        qrCode = undefined;
        waState = 'starting';
        waStartedAt = Date.now();
        syncProgress = 100;
        console.log('WhatsApp terautentikasi, menunggu sesi siap.');
    });
    const markOffline = () => {
        if (whatsapp !== client) return;
        sender = '';
        qrCode = undefined;
        waState = 'offline';
    };
    client.on('disconnected', reason => {
        if (whatsapp !== client) return;
        console.warn(`WhatsApp terputus (${reason || 'unknown'}).`);
        markOffline();
        closeWhatsApp(client).catch(() => {});
    });
    client.on('auth_failure', () => {
        if (whatsapp !== client) return;
        console.error('Autentikasi WhatsApp gagal.');
        markOffline();
    });
    const maxImageBytes = 4 * 1024 * 1024;
    const sendPhoto = async (message, stdin) => {
        // Leave time for PHP to settle the reservation and return a reply before its 36 s deadline.
        let stream;
        const timeout = setTimeout(() => {
            if (!stdin.writableEnded) stdin.end();
            stream?.destroy?.();
        }, 10000);
        try {
            if (message.rawData?.size > maxImageBytes) return;
            const media = await message.downloadMediaStream({ chunkSize: 256 * 1024 });
            if (!media) return;
            stream = media.stream;
            let size = 0;
            const chunks = [];
            for await (const chunk of stream) {
                size += chunk.length;
                if (size > maxImageBytes || stdin.destroyed || stdin.writableEnded) return;
                chunks.push(chunk);
            }
            if (!stdin.writableEnded && !stdin.destroyed) stdin.end(Buffer.concat(chunks));
        } catch {
            // PHP returns the safe media error for an empty stream.
        } finally {
            clearTimeout(timeout);
            if (!stdin.writableEnded) stdin.end();
        }
    };
    let paiInFlight = 0;
    client.on('message', async message => {
        if (whatsapp !== client || !sender || !chatId.test(message.from) || message.fromMe) return;
        const image = message.type === 'image' && message.hasMedia && !message.rawData?.isViewOnce;
        if (typeof message.body !== 'string' || (!image && message.type !== 'chat')) return;
        const command = message.body.trim();
        if (!image && !command) return;
        const linking = !image && /^(?:PUTU [a-f0-9]{48}|STOP)$/i.test(command);
        const args = [join(__dirname, '../bin/whatsapp-link.php'), sender, message.from];
        if (!linking) {
            const messageId = message.id?._serialized;
            if (!messageId || paiInFlight >= 4) return;
            paiInFlight++;
            args.push(messageId);
            if (image) args.push('image');
        }
        try {
            const child = runPhp('/usr/bin/php', args, { timeout: linking ? 10000 : image ? 36000 : 26000 });
            const { stdin } = child.child;
            stdin.on('error', () => {});
            if (image) {
                let header = '';
                const ready = chunk => {
                    header += chunk;
                    if (!header.startsWith('READY\n')) return;
                    child.child.stdout.off('data', ready);
                    void sendPhoto(message, stdin);
                };
                child.child.stdout.on('data', ready);
                stdin.write(JSON.stringify(Array.from(command).slice(0, 701).join('')) + '\n');
            } else {
                stdin.end(command.slice(0, 750));
            }
            const { stdout } = await child;
            const reply = (image ? stdout.replace(/^READY\n/, '') : stdout).trim();
            if (reply && whatsapp === client) {
                await client.sendMessage(message.from, reply, { linkPreview: false, sendSeen: false });
            }
        } catch {
            console.error('Gagal memproses pesan WhatsApp PUTU.');
        } finally {
            if (!linking) paiInFlight--;
        }
    });
    client.initialize().catch(async error => {
        const reason = String(error?.message ?? error).match(/^(?:auth timeout|Waiting failed|net::ERR_[A-Z_]+|Navigation timeout|Failed to launch the browser process|Profile in use|Cannot read properties of undefined)/)?.[0] || error?.name || 'startup';
        console.error(`WhatsApp belum siap (${reason}). Web Push tetap berjalan.`);
        await closeWhatsApp(client).catch(() => {});
        markOffline();
    });
}

function canReconnect() {
    return !reconnecting && (waState === 'disabled' || waState === 'offline'
        || (waState === 'starting' && Date.now() - waStartedAt > (syncProgress === null ? 60000 : 300000)));
}

async function reconnectWhatsApp() {
    if (!canReconnect()) return { code: 409 };
    reconnecting = true;
    waState = 'starting';
    waStartedAt = Date.now();
    qrCode = undefined;
    try {
        if (whatsapp?.pupBrowser?.connected) await closeWhatsApp(whatsapp);
        if (!whatsappEnabled) {
            writeFileSync(whatsappFlag, '', { flag: 'a', mode: 0o600 });
            whatsappEnabled = true;
        }
        startWhatsApp();
        return { code: 202 };
    } catch {
        waState = 'offline';
        return { code: 503 };
    } finally {
        reconnecting = false;
    }
}

let nextQrRefresh = 0;
async function refreshWhatsAppQr() {
    const client = whatsapp;
    if (!client?.pupPage || sender || reconnecting || !['starting', 'pairing'].includes(waState)) return { code: 409 };
    if (Date.now() < nextQrRefresh) return { code: 429 };
    nextQrRefresh = Date.now() + 10000;
    try {
        const code = await client.pupPage.evaluate(async () => {
            const ref = () => document.querySelector('[data-ref] canvas')?.closest('[data-ref]')?.dataset.ref;
            const previous = ref();
            if (!previous) return 409;
            if (location.pathname.startsWith('/login')) {
                window.require('WAWebBackendEventBus').BackendEventBus.triggerRefreshQR();
            } else {
                const state = window.require('WAWebSocketModel').Socket.state;
                if (!['UNPAIRED', 'UNPAIRED_IDLE'].includes(state)) return 409;
                window.require('WAWebLaunchSocketUtils').refreshQR();
            }
            for (let i = 0; i < 20; i++) {
                await new Promise(resolve => setTimeout(resolve, 200));
                if (ref() && ref() !== previous) return 200;
            }
            return 504;
        });
        return { code: client === whatsapp && !sender ? code : 409 };
    } catch {
        return { code: 503 };
    }
}

function whatsappQrImage(value) {
    // qrcode-terminal already ships the QR encoder used by --show-qr.
    const QRCode = require('qrcode-terminal/vendor/QRCode');
    const { L } = require('qrcode-terminal/vendor/QRCode/QRErrorCorrectLevel');
    const qr = new QRCode(-1, L);
    qr.addData(value);
    qr.make();
    const size = qr.getModuleCount() + 8;
    const path = qr.modules.map((row, y) => row.map((dark, x) => dark ? `M${x + 4} ${y + 4.5}h1` : '').join('')).join('');
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${size} ${size}" shape-rendering="crispEdges"><path fill="white" d="M0 0h${size}v${size}H0z"/><path stroke="black" d="${path}"/></svg>`;
    return 'data:image/svg+xml;base64,' + Buffer.from(svg).toString('base64');
}

async function whatsappStatus() {
    let image = null;
    const pairingScreen = () => waState === 'starting' || waState === 'pairing';
    const client = whatsapp;
    if (pairingScreen() && client?.pupPage) {
        // Prefer the actual WhatsApp Web canvas even after the library emits a reconstructed QR.
        const nativeQr = await client.pupPage.evaluate(() =>
            document.querySelector('[data-ref] canvas')?.toDataURL('image/png') ?? null
        ).catch(() => null);
        if (client === whatsapp && pairingScreen() && nativeQr?.startsWith('data:image/png;base64,')) {
            image = nativeQr;
        }
    }
    if (!image && qrCode) image = whatsappQrImage(qrCode);
    const progress = !image && waState === 'starting' ? syncProgress : null;
    return { code: 200, state: image ? 'pairing' : waState, progress, sender, reconnect: !image && canReconnect(), image };
}

function validSubscription(subscription) {
    const endpoint = subscription?.endpoint;
    const { p256dh, auth } = subscription?.keys ?? {};
    if (typeof endpoint !== 'string' || endpoint.length > 2048 || !URL.canParse(endpoint)
        || typeof p256dh !== 'string' || !/^[A-Za-z0-9_-]{87}$/.test(p256dh)
        || typeof auth !== 'string' || !/^[A-Za-z0-9_-]{22}$/.test(auth)) return false;

    const url = new URL(endpoint);
    const host = url.hostname;
    const allowedHost = (
        host === 'fcm.googleapis.com' || host === 'updates.push.services.mozilla.com' ||
        host === 'web.push.apple.com' || host.endsWith('.push.apple.com') ||
        host.endsWith('.notify.windows.com')
    );
    if (!allowedHost || url.protocol !== 'https:' || url.port || url.username || url.password || url.hash) return false;

    const publicKey = Buffer.from(p256dh, 'base64url');
    const secret = Buffer.from(auth, 'base64url');
    if (publicKey[0] !== 4 || publicKey.toString('base64url') !== p256dh
        || secret.toString('base64url') !== auth) return false;
    try {
        ECDH.convertKey(publicKey, 'prime256v1');
        return true;
    } catch {
        return false;
    }
}

async function handle(input) {
    if (input.action === 'status') return { code: 200, publicKey: keys.publicKey, sender };
    if (input.action === 'qr') {
        // The code painted by current WhatsApp Web includes a prefix absent from the library's event.
        // This private socket is also used by --show-qr. Never log the pairing code.
        const client = whatsapp;
        const painted = await client?.pupPage?.evaluate(() => {
            const holder = document.querySelector('[data-ref]');
            return holder?.querySelector('canvas') ? holder.getAttribute('data-ref') : null;
        }).catch(() => null);
        return { code: 200, qr: client === whatsapp && painted ? painted : qrCode, sender };
    }
    if (input.action === 'wa_debug') return whatsappStatus();
    if (input.action === 'wa_refresh_qr') return refreshWhatsAppQr();
    if (input.action === 'wa_reconnect') return reconnectWhatsApp();
    if (input.action === 'whatsapp' && chatId.test(input.target) && typeof input.text === 'string') {
        if (!sender) return { code: 503 };
        if (input.sender !== sender) return { code: 422 };
        const message = await whatsapp.sendMessage(input.target, input.text, {
            linkPreview: false, sendSeen: false, waitUntilMsgSent: true,
        });
        return { code: message?.id ? 200 : 422 };
    }
    if (input.action === 'web_validate' || input.action === 'web') {
        if (!validSubscription(input.subscription)) return { code: 400 };
        if (input.action === 'web_validate') return { code: 200 };
        const ttl = input.ttl ?? 120;
        if (!Number.isInteger(ttl) || ttl < 1 || ttl > 3600) return { code: 422 };
        try {
            await webPush.sendNotification(input.subscription, JSON.stringify(input.payload), { TTL: ttl, timeout: 5000 });
            return { code: 200 };
        } catch (error) {
            const code = [404, 410, 429].includes(error.statusCode) ? error.statusCode : 503;
            const header = error.headers?.['retry-after'] ?? '';
            const seconds = /^\d+$/.test(header) ? Number(header) : Math.ceil((Date.parse(header) - Date.now()) / 1000);
            return { code, retryAfter: Number.isSafeInteger(seconds) && seconds > 0 ? seconds : 0 };
        }
    }
    return { code: 400 };
}

const server = createServer(socket => {
    socket.setEncoding('utf8');
    socket.setTimeout(8000, () => socket.destroy());
    socket.on('error', () => {});
    let body = '';
    const receive = async chunk => {
        body += chunk;
        if (body.length > 16384) return socket.destroy();
        if (!body.endsWith('\n')) return;
        socket.off('data', receive);
        try {
            socket.end(JSON.stringify(await handle(JSON.parse(body))) + '\n');
        } catch {
            socket.end('{"code":503}\n');
        }
    };
    socket.on('data', receive);
});
server.on('listening', () => {
    console.log('Gateway notifikasi siap.');
    startWhatsApp();
});
server.once('error', error => {
    if (error.code !== 'EADDRINUSE' || !lstatSync(socketPath).isSocket()) throw error;
    const probe = createConnection(socketPath, () => {
        probe.destroy();
        console.error('Gateway lain sudah berjalan.');
        process.exitCode = 1;
    });
    probe.on('error', failure => {
        if (failure.code !== 'ECONNREFUSED') throw failure;
        unlinkSync(socketPath);
        server.listen(socketPath);
    });
});
server.listen(socketPath);
process.on('SIGTERM', async () => {
    await closeWhatsApp(whatsapp).catch(() => {});
    process.exit(0);
});
