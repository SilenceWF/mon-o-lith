const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

/** JSON request with the CSRF token; throws with the server's message on failure. */
export async function send(url, method, body) {
    const res = await fetch(url, {
        method,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: body ? JSON.stringify(body) : undefined,
    });
    if (!res.ok) {
        let message = '';
        try {
            const data = await res.json();
            message = data.message || Object.values(data.errors || {}).flat()[0] || '';
        } catch (e) {
            /* not JSON */
        }
        const error = new Error(message || `HTTP ${res.status}`);
        error.status = res.status;
        throw error;
    }
    return res.json().catch(() => ({}));
}

export const toast = (text) => window.dispatchEvent(new CustomEvent('toast', { detail: text }));
