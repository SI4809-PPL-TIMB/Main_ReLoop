if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker
            .register('/sw.js')
            .catch((error) => {
                console.error('Gagal mendaftarkan Service Worker ReLoop:', error);
            });
    });
}
