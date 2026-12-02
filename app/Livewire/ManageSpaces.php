<?php

namespace App\Livewire;

use App\Enums\RoleName;
use App\Models\Space;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Gestión de espacios (sprint 6, primer CRUD Livewire): listar, crear, editar y borrar en la misma
 * pantalla. Sustituye a Manager\SpaceController y a UpdateSpaceRequest.
 *
 * Quién puede hacer qué lo decide SpacePolicy, y se comprueba en cada acción, no solo en la ruta:
 * - viewManagement: entrar (middleware de la ruta). El administrador ve todos; el responsable, los suyos.
 * - create y delete: solo el administrador.
 * - update: el administrador, cualquiera; el responsable, solo los suyos.
 *
 * El id del espacio que se edita está bloqueado (#[Locked]) y en cada acción se recarga el espacio de
 * la base de datos y se autoriza otra vez: lo que manda el navegador no se da por bueno.
 */
#[Title('Espacios')]
class ManageSpaces extends Component
{
    /** Una hora "H:i" en punto o y media: las reservas van en bloques de 30 minutos. */
    private const HALF_HOUR = '/^([01]\d|2[0-3]):(00|30)$/';

    /** Espacio que se está editando; null mientras se crea uno nuevo. El cliente no lo puede cambiar. */
    #[Locked]
    public ?int $editingId = null;

    /** Si el formulario (crear o editar) está abierto. */
    #[Locked]
    public bool $showForm = false;

    public string $name = '';

    public string $description = '';

    public string $location = '';

    /** Antelación mínima para cancelar, en horas. Texto porque así llega del input; se valida como entero. */
    public string $noticeHours = '24';

    /** Solo al crear: cambiarlo después podría dejar fuera de horario reservas que ya existen. */
    public string $opensAt = '08:00';

    public string $closesAt = '20:00';

    /** Solo al crear: el responsable del espacio. */
    public string $managerId = '';

    public ?string $notice = null;

    public ?string $problem = null;

    /**
     * Las reglas cambian si se crea o se edita: el horario y el responsable solo se eligen al crear.
     *
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255', Rule::unique('spaces', 'name')->ignore($this->editingId)],
            'description' => ['nullable', 'string', 'max:2000'],
            'location' => ['required', 'string', 'max:255'],
            'noticeHours' => ['required', 'integer', 'min:0', 'max:65535'],
        ];

        if ($this->editingId === null) {
            $rules += [
                'opensAt' => ['required', 'regex:'.self::HALF_HOUR],
                // Sin una apertura válida no hay con qué comparar y "after" daría un error engañoso.
                'closesAt' => ['required', 'regex:'.self::HALF_HOUR, Rule::when(preg_match(self::HALF_HOUR, $this->opensAt) === 1, 'after:opensAt')],
                'managerId' => ['required', 'integer', Rule::in(array_keys($this->managerOptions()))],
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'name.required' => __('El nombre es obligatorio.'),
            'name.string' => __('El nombre no es válido.'),
            'name.max' => __('El nombre no puede superar los :max caracteres.'),
            'name.unique' => __('Ya existe un espacio con ese nombre.'),
            'description.string' => __('La descripción no es válida.'),
            'description.max' => __('La descripción no puede superar los :max caracteres.'),
            'location.required' => __('La ubicación es obligatoria.'),
            'location.string' => __('La ubicación no es válida.'),
            'location.max' => __('La ubicación no puede superar los :max caracteres.'),
            'noticeHours.required' => __('La antelación de cancelación es obligatoria.'),
            'noticeHours.integer' => __('La antelación de cancelación debe ser un número entero de horas.'),
            'noticeHours.min' => __('La antelación de cancelación no puede ser negativa.'),
            'noticeHours.max' => __('La antelación de cancelación no puede superar :max horas.'),
            'opensAt.required' => __('La hora de apertura es obligatoria.'),
            'opensAt.regex' => __('La hora de apertura debe ser en punto o y media (por ejemplo, 08:00 o 08:30).'),
            'closesAt.required' => __('La hora de cierre es obligatoria.'),
            'closesAt.regex' => __('La hora de cierre debe ser en punto o y media (por ejemplo, 20:00 o 20:30).'),
            'closesAt.after' => __('La hora de cierre tiene que ser posterior a la de apertura.'),
            'managerId.required' => __('Elige el responsable del espacio.'),
            'managerId.integer' => __('El responsable no es válido.'),
            'managerId.in' => __('El responsable tiene que ser un usuario con el rol de responsable de espacio.'),
        ];
    }

    /**
     * Validación en vivo: cada campo se comprueba al salir de él (wire:model.blur), no solo al guardar.
     */
    public function updated(string $property): void
    {
        if (array_key_exists($property, $this->rules())) {
            $this->validateOnly($property);
        }
    }

    public function create(): void
    {
        Gate::authorize('create', Space::class);

        $this->resetForm();
        $this->showForm = true;
    }

    /**
     * Abre el formulario con los datos del espacio. Se busca entre los que puede gestionar el usuario
     * y además se autoriza: un id ajeno da 404 o 403, nunca los datos de otro espacio.
     */
    public function edit(int $spaceId): void
    {
        $space = $this->findSpace($spaceId);
        Gate::authorize('update', $space);

        $this->resetForm();
        $this->editingId = $space->id;
        $this->name = $space->name;
        $this->description = (string) $space->description;
        $this->location = $space->location;
        $this->noticeHours = (string) $space->cancellation_notice_hours;
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->notice = null;
        $this->problem = null;
        $this->trimText();

        if ($this->editingId === null) {
            Gate::authorize('create', Space::class);
            $this->validate();

            Space::create([
                ...$this->commonData(),
                'manager_id' => (int) $this->managerId,
                'opens_at' => $this->opensAt.':00',
                'closes_at' => $this->closesAt.':00',
            ]);

            $this->notice = __('Espacio creado.');
        } else {
            // Se recarga y se autoriza otra vez: entre abrir el formulario y guardar pueden pasar cosas.
            $space = $this->findSpace($this->editingId);
            Gate::authorize('update', $space);
            $this->validate();

            // Solo los campos editables: el responsable y el horario no se tocan al editar.
            $space->update($this->commonData());

            $this->notice = __('Espacio actualizado.');
        }

        $this->closeForm();
    }

    /**
     * Borra un espacio. La base de datos no deja borrar un espacio con recursos (restrictOnDelete):
     * se comprueba antes para dar un mensaje claro en vez de un error 500.
     */
    public function delete(int $spaceId): void
    {
        $this->notice = null;
        $this->problem = null;

        $space = $this->findSpace($spaceId);
        Gate::authorize('delete', $space);

        $resources = $space->resources()->count();

        if ($resources > 0) {
            $this->problem = trans_choice(
                '{1} No se puede borrar «:name»: tiene 1 recurso. Bórralo o muévelo antes.|[2,*] No se puede borrar «:name»: tiene :count recursos. Bórralos o muévelos antes.',
                $resources,
                ['name' => $space->name],
            );

            return;
        }

        $space->delete();

        if ($this->editingId === $space->id) {
            $this->closeForm();
        }

        $this->notice = __('Espacio «:name» borrado.', ['name' => $space->name]);
    }

    public function closeForm(): void
    {
        $this->resetForm();
        $this->showForm = false;
        unset($this->spaces);
    }

    /**
     * Los espacios que puede gestionar el usuario, con su número de recursos.
     *
     * @return Collection<int, Space>
     */
    #[Computed]
    public function spaces(): Collection
    {
        return $this->user()->manageableSpaces()
            ->with('manager')
            ->withCount('resources')
            ->orderBy('name')
            ->get();
    }

    /**
     * Usuarios que pueden ser responsables de un espacio: los que tienen ese rol.
     *
     * @return array<int, string>
     */
    public function managerOptions(): array
    {
        return User::role(RoleName::SpaceManager->value)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    public function render(): View
    {
        return view('livewire.manage-spaces', [
            'managers' => $this->showForm && $this->editingId === null ? $this->managerOptions() : [],
        ]);
    }

    /**
     * Auditoría de validación (sprint 6, parte 7): se valida lo mismo que se guarda. Livewire no pasa
     * por el middleware TrimStrings, así que sin esto " Sala" pasaría la regla unique (no existe con
     * el espacio delante) y al guardarse como "Sala" chocaría con el índice único de la base.
     */
    private function trimText(): void
    {
        $this->name = trim($this->name);
        $this->description = trim($this->description);
        $this->location = trim($this->location);
    }

    /**
     * @return array{name: string, description: string|null, location: string, cancellation_notice_hours: int}
     */
    private function commonData(): array
    {
        return [
            'name' => trim($this->name),
            'description' => trim($this->description) === '' ? null : trim($this->description),
            'location' => trim($this->location),
            'cancellation_notice_hours' => (int) $this->noticeHours,
        ];
    }

    /**
     * Un espacio entre los que el usuario puede gestionar (404 si no está). Para el borrado y la
     * edición la policy decide además qué puede hacer con él.
     */
    private function findSpace(int $spaceId): Space
    {
        return $this->user()->manageableSpaces()->findOrFail($spaceId);
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'name', 'description', 'location', 'noticeHours', 'opensAt', 'closesAt', 'managerId');
        $this->resetErrorBag();
    }
}
