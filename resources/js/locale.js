/**
 * A6: cambio de idioma sin recargar la página.
 *
 * 1. Guarda el idioma con el mismo formulario de siempre, pero pedido como JSON.
 * 2. Los componentes Livewire se repintan solos con el evento "locale-changed" (WithLiveLocale) y
 *    conservan lo que hay escrito en sus formularios.
 * 3. El resto (menú, título y páginas sin Livewire) se compara con la misma página pedida en el idioma
 *    nuevo, y Alpine.morph cambia solo lo que es distinto.
 *
 * Si algo falla, el formulario se envía de la forma normal.
 */
let switching = false;

document.addEventListener('submit', async (event) => {
    const form = event.target;

    if (!form.matches('[data-locale-form]') || !window.Alpine?.morph) {
        return;
    }

    event.preventDefault();

    if (switching) {
        return;
    }

    switching = true;
    const locale = event.submitter.value;

    try {
        await saveLocale(form, locale);
        window.Livewire.dispatch('locale-changed');
        await translatePage();
    } catch {
        submitNormally(form, locale);
    } finally {
        switching = false;
    }
});

async function saveLocale(form, locale) {
    const body = new FormData(form);
    body.set('locale', locale);

    const response = await fetch(form.action, { method: 'POST', body, headers: { Accept: 'application/json' } });

    if (!response.ok) {
        throw new Error(`No se ha podido guardar el idioma (${response.status}).`);
    }
}

async function translatePage() {
    const response = await fetch(window.location.href, { headers: { Accept: 'text/html' } });

    if (!response.ok) {
        throw new Error(`No se ha podido leer la página (${response.status}).`);
    }

    const page = new DOMParser().parseFromString(await response.text(), 'text/html');

    document.documentElement.lang = page.documentElement.lang;
    document.title = page.title;

    for (const selector of ['body > header', 'body > main']) {
        window.Alpine.morph(document.querySelector(selector), page.querySelector(selector).outerHTML, {
            updating(element, newElement, childrenOnly, skip) {
                // Los componentes Livewire se repintan ellos mismos; aquí perderían su estado.
                if (element.nodeType === Node.ELEMENT_NODE && element.hasAttribute('wire:id')) {
                    skip();
                }
            },
        });
    }
}

function submitNormally(form, locale) {
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'locale';
    input.value = locale;
    form.append(input);
    form.submit();
}
