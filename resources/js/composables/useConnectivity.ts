import { onUnmounted, ref } from "vue";

// Connectivity state (F12.6, E12.5): the browser's own view of
// connectivity — `navigator.onLine` plus the online/offline window
// events. This reports whether the browser thinks it is online, not a
// server heartbeat; a captive portal or a dead uplink can still read
// as online. Listeners are removed on unmount.
export function useConnectivity() {
    const isOnline = ref(navigator.onLine);

    function onOnline(): void {
        isOnline.value = true;
    }

    function onOffline(): void {
        isOnline.value = false;
    }

    window.addEventListener("online", onOnline);
    window.addEventListener("offline", onOffline);

    onUnmounted(() => {
        window.removeEventListener("online", onOnline);
        window.removeEventListener("offline", onOffline);
    });

    return { isOnline };
}
