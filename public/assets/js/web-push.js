const pushForm = document.getElementById('web-push-form');
const pushButton = pushForm.querySelector('button');
const pushStatus = pushForm.querySelector('[role="status"]');

if (!window.isSecureContext || !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
    pushStatus.textContent = putuText('Notifikasi membutuhkan HTTPS atau localhost dan browser yang mendukung Web Push.', "Notifications need HTTPS or localhost and a browser that supports Web Push.");
} else {
    pushButton.disabled = false;
    pushButton.addEventListener('click', async () => {
        pushButton.disabled = true;
        try {
            if (await Notification.requestPermission() !== 'granted') {
                pushStatus.textContent = putuText('Izin notifikasi belum diberikan. Cek pengaturan situs di browser.', "Notification permission is missing. Check this site's browser settings.");
                return;
            }
            await navigator.serviceWorker.register(pushForm.dataset.worker);
            const registration = await navigator.serviceWorker.ready;
            const publicKey = pushForm.dataset.key.replace(/-/g, '+').replace(/_/g, '/');
            const key = Uint8Array.from(atob(publicKey), char => char.charCodeAt(0));
            let subscription = await registration.pushManager.getSubscription();
            const oldKey = new Uint8Array(subscription?.options.applicationServerKey ?? []);
            if (subscription && (oldKey.length !== key.length || oldKey.some((value, index) => value !== key[index]))) {
                if (pushForm.dataset.test === '1') {
                    pushStatus.textContent = putuText('Browser memakai kunci lama. Hubungkan ulang dari Pengaturan PUTU.', "Your browser uses an old key. Reconnect it in PUTU Settings.");
                    return;
                }
                await subscription.unsubscribe();
                subscription = null;
            }
            subscription ??= await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
            pushForm.elements.subscription.value = JSON.stringify(subscription);
            pushForm.requestSubmit();
        } catch {
            pushStatus.textContent = putuText('Browser belum bisa dihubungkan. Cek izin lalu coba lagi.', "Could not connect this browser. Check permissions and retry.");
        } finally {
            pushButton.disabled = false;
        }
    });
}
