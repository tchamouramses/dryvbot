type DtRemoteMessage = {
    type?: string;
    [key: string]: unknown;
};

const DEFAULT_RECONNECT_DELAY_MS = 1500;
const MAX_RECONNECT_DELAY_MS = 10000;

let socket: WebSocket | null = null;
let hasStarted = false;
let reconnectAttempts = 0;
let reconnectTimer: number | null = null;

function getRemoteSocketUrl(): string {
    return (import.meta.env.VITE_DT_REMOTE_SOCKET_URL ?? '').trim();
}

function scheduleReconnect(): void {
    if (!hasStarted || reconnectTimer !== null) {
        return;
    }

    const delay = Math.min(DEFAULT_RECONNECT_DELAY_MS * (reconnectAttempts + 1), MAX_RECONNECT_DELAY_MS);

    reconnectTimer = window.setTimeout(() => {
        reconnectTimer = null;
        connect();
    }, delay);
}

function sendJson(payload: Record<string, unknown>): void {
    if (!socket || socket.readyState !== WebSocket.OPEN) {
        return;
    }

    socket.send(JSON.stringify(payload));
}

function handleMessage(rawData: unknown): void {
    if (typeof rawData !== 'string') {
        return;
    }

    try {
        const payload = JSON.parse(rawData) as DtRemoteMessage;
        console.log(payload);
        

        window.dispatchEvent(
            new CustomEvent<DtRemoteMessage>('dt:remote-message', {
                detail: payload,
            }),
        );

        if (payload.type === 'status') {
            console.debug('[DT-REMOTE] status:', payload);
        }
    } catch {
        console.warn('[DT-REMOTE] Received non-JSON message from remote socket');
    }
}

function connect(): void {
    const url = getRemoteSocketUrl();

    if (url === '') {
        console.info('[DT-REMOTE] No VITE_DT_REMOTE_SOCKET_URL configured, skipping remote socket subscription');
        return;
    }

    socket = new WebSocket(url);

    socket.addEventListener('open', () => {
        reconnectAttempts = 0;
        console.info('[DT-REMOTE] Connected:', url);

        // Bootstrap queries expected by the remote DT server.
        sendJson({ type: 'list_rooms' });
        sendJson({ type: 'get_status' });
        // sendJson({ type: 'room_command', room: 'salle_102' });
    });

    socket.addEventListener('message', (event: MessageEvent) => {
        handleMessage(event.data);
    });

    socket.addEventListener('error', () => {
        console.error('[DT-REMOTE] Socket error');
    });

    socket.addEventListener('close', () => {
        reconnectAttempts += 1;
        console.warn('[DT-REMOTE] Disconnected, reconnecting...');
        scheduleReconnect();
    });
}

export function startRemoteDtSocketSubscription(): void {
    if (typeof window === 'undefined' || hasStarted) {
        return;
    }

    hasStarted = true;
    connect();
}
