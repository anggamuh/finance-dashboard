const lifetime = 12 * 60 * 60 * 1000;
export const deviceKey = 'outbound-device';

export function savedDevice() {
    try {
        return JSON.parse(localStorage.getItem(deviceKey) || 'null');
    } catch {
        return null;
    }
}

export function rememberDevice(root, trusted) {
    const device = { user: root.user, sheets: root.sheets, trusted };
    if (!trusted) device.until = Date.now() + lifetime;
    localStorage.setItem(deviceKey, JSON.stringify(device));
}

export function restoreDevice(root) {
    const device = savedDevice();
    if (!root.offline) {
        const trusted = device?.user === root.user && device?.trusted === true;
        rememberDevice(root, trusted);
        return trusted;
    }
    if (
        !device?.user ||
        (device.trusted !== true && !(device.until > Date.now()))
    ) {
        document.querySelector('#app').textContent =
            'Sambungkan internet lalu buka ulang scanner untuk memulai sesi offline.';
        throw Error('Offline session expired');
    }
    root.user = device.user;
    root.sheets = device.sheets;
    return device.trusted === true;
}
