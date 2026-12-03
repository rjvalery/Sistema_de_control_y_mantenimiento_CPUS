/**
 * Utilidad compartida para manejo resiliente de CSRF en formularios operativos
 * (Diagnóstico CPU, Soplado, Portátiles y Evidencia de Portátiles).
 */
(function (window) {
    'use strict';

    let ultimoRefrescoMs = 0;

    function obtenerToken(form) {
        const tokenMeta = document.querySelector('meta[name="csrf-token"]');
        if (tokenMeta && tokenMeta.getAttribute('content')) {
            return tokenMeta.getAttribute('content');
        }
        const tokenInput = form
            ? form.querySelector('input[name="_token"]')
            : document.querySelector('input[name="_token"]');
        return (tokenInput && tokenInput.value) ? tokenInput.value : '';
    }

    function aplicarTokenEnDom(nuevoToken) {
        if (!nuevoToken) return;
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) {
            meta.setAttribute('content', nuevoToken);
        }
        document.querySelectorAll('input[name="_token"]').forEach(function (input) {
            input.value = nuevoToken;
        });
    }

    async function refrescarToken(refreshUrl) {
        const url = refreshUrl || (window.AppUrls && window.AppUrls.refreshCsrf);
        if (!url) return null;

        try {
            const res = await fetch(url, {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            });

            if (res.ok) {
                const data = await res.json();
                if (data && data.token) {
                    aplicarTokenEnDom(data.token);
                    ultimoRefrescoMs = Date.now();
                    return data.token;
                }
            }
        } catch (e) {
            console.warn('Heartbeat/Refresco CSRF no completado:', e);
        }

        return null;
    }

    function iniciarHeartbeat(refreshUrl) {
        const url = refreshUrl || (window.AppUrls && window.AppUrls.refreshCsrf);
        if (!url) return;

        // Refresco periódico cada 10 minutos para mantener viva la sesión
        setInterval(function () {
            refrescarToken(url);
        }, 10 * 60 * 1000);

        // Al volver a la pestaña tras inactividad, sincronizar token (con throttle de 60s)
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible' && (Date.now() - ultimoRefrescoMs) > 60 * 1000) {
                refrescarToken(url);
            }
        });
    }

    /**
     * Ejecuta un POST AJAX con FormData enviando _token + X-CSRF-TOKEN + Accept: application/json.
     * Si el servidor responde 419 (CSRF Mismatch), renueva el token vía /refresh-csrf y reintenta 1 vez.
     */
    async function postConReintentoCsrf(url, construirFormData, opciones) {
        const opts = opciones || {};
        const form = opts.form || null;
        const refreshUrl = opts.refreshUrl || (window.AppUrls && window.AppUrls.refreshCsrf);

        async function ejecutar(intento) {
            const token = obtenerToken(form);
            const formData = construirFormData();
            if (token) {
                formData.set('_token', token);
            }

            const response = await fetch(url, {
                method: 'POST',
                body: formData,
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': token || '',
                    'Accept': 'application/json'
                }
            });

            if (response.status === 419 && intento === 1) {
                if (typeof opts.onReintento === 'function') {
                    opts.onReintento();
                }
                const nuevoToken = await refrescarToken(refreshUrl);
                if (nuevoToken) {
                    return ejecutar(2);
                }
            }

            if (response.status === 401 || (response.redirected && response.url.includes('/login'))) {
                throw new Error('Tu sesión ha expirado por inactividad. Abre una pestaña nueva, inicia sesión y luego regresa aquí para pulsar "Guardar" sin perder tus datos.');
            }

            const text = await response.text();
            let data;
            try {
                data = JSON.parse(text);
            } catch (e) {
                if (response.status === 419) {
                    throw new Error('El token de seguridad expiró. Por favor recarga o pulsa "Guardar" nuevamente.');
                }
                throw new Error('Respuesta inesperada del servidor.');
            }

            if (response.status === 419) {
                throw new Error(data.message || 'El token de seguridad expiró. Por favor pulsa "Guardar" nuevamente.');
            }

            return { response: response, data: data };
        }

        return ejecutar(1);
    }

    window.CsrfHelper = {
        obtenerToken: obtenerToken,
        refrescarToken: refrescarToken,
        iniciarHeartbeat: iniciarHeartbeat,
        postConReintentoCsrf: postConReintentoCsrf
    };
})(window);
