/**
 * A7: editor WYSIWYG (Tiptap) del componente x-form.editor.
 *
 * Alpine guarda qué botones están activos; Tiptap, el documento. El HTML se copia a la propiedad
 * Livewire mientras se escribe, sin petición, y se envía al salir del editor (como wire:model.blur). El
 * servidor lo limpia siempre: App\Support\RichText.
 */
const commands = {
    bold: (chain) => chain.toggleBold(),
    italic: (chain) => chain.toggleItalic(),
    underline: (chain) => chain.toggleUnderline(),
    heading: (chain) => chain.toggleHeading({ level: 3 }),
    bulletList: (chain) => chain.toggleBulletList(),
    orderedList: (chain) => chain.toggleOrderedList(),
};

document.addEventListener('alpine:init', () => {
    window.Alpine.data('richEditor', ({ name, id }) => {
        // Fuera de los datos de Alpine: sus proxies reactivos rompen el estado interno de Tiptap.
        let editor = null;
        let destroyed = false;

        return {
            active: {},

            async init() {
                // Se descarga solo en las pantallas que tienen un editor.
                const [{ Editor }, { StarterKit }] = await Promise.all([import('@tiptap/core'), import('@tiptap/starter-kit')]);

                if (destroyed) {
                    return;
                }

                editor = new Editor({
                    element: this.$refs.content,
                    extensions: [
                        // Solo lo que tiene botón y deja pasar RichText::TAGS.
                        StarterKit.configure({
                            heading: { levels: [3] },
                            blockquote: false,
                            code: false,
                            codeBlock: false,
                            horizontalRule: false,
                            link: false,
                            strike: false,
                        }),
                    ],
                    content: this.$wire.get(name),
                    editorProps: {
                        attributes: {
                            id,
                            role: 'textbox',
                            'aria-multiline': 'true',
                            'aria-labelledby': `${id}-label`,
                            'aria-describedby': `${id}-error`,
                            class: 'rich-text min-h-24 px-3 py-2 text-sm',
                        },
                    },
                    onUpdate: () => this.$wire.set(name, editor.isEmpty ? '' : editor.getHTML(), false),
                    onBlur: () => this.$wire.$commit(),
                    onTransaction: () => this.readActive(),
                });
            },

            run(command) {
                commands[command](editor.chain().focus()).run();
            },

            focus() {
                editor?.commands.focus();
            },

            readActive() {
                this.active = Object.fromEntries(Object.keys(commands).map((command) => [command, editor?.isActive(command) ?? false]));
            },

            destroy() {
                destroyed = true;
                editor?.destroy();
            },
        };
    });
});
