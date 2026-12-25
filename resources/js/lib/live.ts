import { api } from '@/lib/api';
import { usePage } from '@inertiajs/react';
import type Pusher from 'pusher-js';
import { useEffect, useRef } from 'react';

export interface LiveConfig {
    key: string;
    host: string | null;
    port: number;
    tls: boolean;
}

/** The conversation that changed, or null when the page may have missed something. */
type Listener = (conversation: number | null) => void;

const listeners = new Set<Listener>();
let client: Pusher | null = null;
let current = '';

const tell = (conversation: number | null) => listeners.forEach((listener) => listener(conversation));

/** False while the live server is off or out of reach. Pages then ask the site by themselves. */
export const isLive = () => client?.connection.state === 'connected';

/** One connection for the whole site, kept while the visitor moves between pages. */
async function connect(live: LiveConfig, handle: string) {
    if (current === handle) return;
    current = handle;
    client?.disconnect();

    const { default: Pusher } = await import('pusher-js');
    if (current !== handle) return;
    client = new Pusher(live.key, {
        cluster: '',
        wsHost: live.host ?? window.location.hostname,
        wsPort: live.port,
        wssPort: live.port,
        forceTLS: live.tls,
        enabledTransports: [live.tls ? 'wss' : 'ws'],
        channelAuthorization: {
            endpoint: '/broadcasting/auth',
            transport: 'ajax',
            customHandler: ({ socketId, channelName }, done) =>
                api<{ auth: string }>('/broadcasting/auth', 'POST', { socket_id: socketId, channel_name: channelName }).then(
                    (data) => done(null, data),
                    (error) => done(error, null),
                ),
        },
    });
    const channel = client.subscribe(`private-user.${handle}`);
    channel.bind('chat', ({ conversation }: { conversation: number }) => tell(conversation));
    // Also after a lost connection comes back
    channel.bind('pusher:subscription_succeeded', () => tell(null));
}

/** Calls the listener when any conversation of the user changes. */
export function useChatEvents(listener: Listener) {
    const { auth, live } = usePage().props;
    const latest = useRef(listener);
    latest.current = listener;

    useEffect(() => {
        if (live && auth.user) connect(live, auth.user.user_handle);
        const call: Listener = (conversation) => latest.current(conversation);
        listeners.add(call);
        return () => {
            listeners.delete(call);
        };
    }, [live, auth.user]);
}
