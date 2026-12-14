if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker
            .register('/sw.js')
            .catch((error) => {
                console.error('Gagal mendaftarkan Service Worker ReLoop:', error);
            });
    });
}

let deferredInstallPrompt = null;

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredInstallPrompt = event;
    window.dispatchEvent(new CustomEvent('reloop:pwa-install-available'));
});

window.addEventListener('appinstalled', () => {
    deferredInstallPrompt = null;
    window.dispatchEvent(new CustomEvent('reloop:pwa-installed'));
});

async function triggerInstallPrompt() {
    if (!deferredInstallPrompt) {
        return null;
    }

    const promptEvent = deferredInstallPrompt;
    deferredInstallPrompt = null;

    await promptEvent.prompt();
    return promptEvent.userChoice;
}

window.ReLoopPWA = {
    canInstall: () => Boolean(deferredInstallPrompt),
    promptInstall: triggerInstallPrompt,
};
