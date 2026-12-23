<?php

namespace App\Livewire;

use App\Enums\ResourceType;
use App\Livewire\Concerns\WithCurrentUser;
use App\Livewire\Concerns\WithLiveLocale;
use App\Models\Resource;
use App\Models\Space;
use App\Models\User;
use App\Rules\RichTextLength;
use App\Rules\UniqueResourceName;
use App\Support\RichText;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Gestión de recursos (sprint 7, tercer CRUD Livewire): listar con filtros, crear, editar, activar o
 * desactivar y borrar en la misma pantalla. Sustituye a Manager\ResourceController, a
 * StoreResourceRequest y a UpdateResourceRequest.
 *
 * Quién puede hacer qué lo decide ResourcePolicy en cada acción:
 * - create y update: el administrador, en cualquier espacio; el responsable, solo en los suyos.
 * - delete: solo el administrador, y solo si el recurso no tiene historia (reservas o incidencias).
 *
 * El recurso se busca siempre entre los de los espacios que gestiona el usuario, y el espacio de
 * destino se valida contra esa misma lista: nadie puede mover un recurso a un espacio ajeno.
 */
#[Title('Recursos')]
class ManageResources extends Component
{
    use WithCurrentUser, WithLiveLocale, WithPagination;

    public const PER_PAGE = 15;

    /** Recurso que se está editando; null mientras se crea uno. El cliente no lo puede cambiar. */
    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public bool $showForm = false;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $spaceFilter = '';

    public string $spaceId = '';

    public string $name = '';

    public string $type = '';

    public string $description = '';

    /** Texto porque así llega del input; se valida como entero. */
    public string $capacity = '';

    public string $hourlyRate = '';

    /** Un recurso inactivo no se puede reservar, pero conserva sus reservas. */
    public bool $active = true;

    public ?string $notice = null;

    public ?string $problem = null;

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'spaceId' => ['required', 'integer', Rule::in(array_keys($this->spaceOptions()))],
            'name' => ['required', 'string', 'max:255', new UniqueResourceName((int) $this->spaceId, $this->resourceBeingEdited())],
            'type' => ['required', Rule::enum(ResourceType::class)],
            'description' => ['nullable', 'string', new RichTextLength(max: 2000)],
            'capacity' => ['required', 'integer', 'min:0', 'max:65535'],
            'hourlyRate' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999.99'],
            'active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'spaceId.required' => __('El espacio es obligatorio.'),
            'spaceId.integer' => __('El espacio no es válido.'),
            'spaceId.in' => __('El espacio no existe o no lo gestionas.'),
            'name.required' => __('El nombre es obligatorio.'),
            'name.string' => __('El nombre no es válido.'),
            'name.max' => __('El nombre no puede superar los :max caracteres.'),
            'type.required' => __('El tipo es obligatorio.'),
            'type.enum' => __('El tipo no es válido.'),
            'description.string' => __('La descripción no es válida.'),
            'capacity.required' => __('La capacidad es obligatoria.'),
            'capacity.integer' => __('La capacidad debe ser un número entero.'),
            'capacity.min' => __('La capacidad no puede ser negativa.'),
            'capacity.max' => __('La capacidad no puede superar :max.'),
            'hourlyRate.required' => __('La tarifa por hora es obligatoria.'),
            'hourlyRate.numeric' => __('La tarifa por hora debe ser un número.'),
            'hourlyRate.decimal' => __('La tarifa por hora admite como máximo dos decimales.'),
            'hourlyRate.min' => __('La tarifa por hora no puede ser negativa.'),
            'hourlyRate.max' => __('La tarifa por hora no puede superar :max.'),
            'active.boolean' => __('El valor de "activo" debe ser 1 o 0.'),
        ];
    }

    /**
     * Validación en vivo al salir de cada campo; los filtros vuelven a la página 1.
     */
    public function updated(string $property): void
    {
        if ($property === 'search' || $property === 'spaceFilter') {
            $this->resetPage();

            return;
        }

        if ($property === 'description') {
            $this->description = RichText::clean($this->description);
        }

        if (array_key_exists($property, $this->rules())) {
            $this->validateOnly($property);
        }
    }

    public function create(): void
    {
        Gate::authorize('create', Resource::class);

        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $resourceId): void
    {
        $resource = $this->findResource($resourceId);
        Gate::authorize('update', $resource);

        $this->resetForm();
        $this->editingId = $resource->id;
        $this->spaceId = (string) $resource->space_id;
        $this->name = $resource->name;
        $this->type = $resource->type->value;
        $this->description = RichText::clean($resource->description);
        $this->capacity = (string) $resource->capacity;
        $this->hourlyRate = $resource->hourly_rate;
        $this->active = $resource->active;
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->notice = null;
        $this->problem = null;
        $this->trimText();

        // Al editar se recarga y se autoriza otra vez: entre abrir el formulario y guardar pueden
        // pasar cosas (por ejemplo, que el espacio cambie de responsable).
        $resource = $this->editingId === null ? null : $this->findResource($this->editingId);
        $resource === null
            ? Gate::authorize('create', Resource::class)
            : Gate::authorize('update', $resource);

        $this->validate();

        // La regla ya limita el espacio a los que gestiona; la policy lo decide con el modelo.
        Gate::authorize('create', [Resource::class, Space::query()->findOrFail((int) $this->spaceId)]);

        if ($resource === null) {
            Resource::create($this->formData());
            $this->notice = __('Recurso creado.');
        } else {
            $resource->update($this->formData());
            $this->notice = __('Recurso actualizado.');
        }

        $this->closeForm();
    }

    /**
     * Borra un recurso que nunca se ha usado. Con reservas o incidencias la base de datos no lo deja
     * borrar (restrictOnDelete): se comprueba antes y se propone desactivarlo, que conserva la historia.
     */
    public function delete(int $resourceId): void
    {
        $this->notice = null;
        $this->problem = null;

        $resource = $this->findResource($resourceId);
        Gate::authorize('delete', $resource);

        if ($resource->slots()->exists() || $resource->incidents()->exists()) {
            $this->problem = __('No se puede borrar «:name» porque tiene reservas o incidencias. Desactívalo para que no se pueda reservar.', ['name' => $resource->name]);

            return;
        }

        $resource->delete();

        if ($this->editingId === $resource->id) {
            $this->closeForm();
        }

        unset($this->resources);
        $this->notice = __('Recurso «:name» borrado.', ['name' => $resource->name]);
    }

    public function closeForm(): void
    {
        $this->resetForm();
        $this->showForm = false;
        unset($this->resources);
    }

    /**
     * Los recursos de los espacios que gestiona el usuario, con los filtros aplicados.
     *
     * @return LengthAwarePaginator<int, \App\Models\Resource>
     */
    #[Computed]
    public function resources(): LengthAwarePaginator
    {
        $search = trim($this->search);

        return $this->manageableResources()
            ->with('space')
            ->when($search !== '', fn (Builder $query) => $query->whereLike('name', "%{$search}%"))
            ->when(ctype_digit($this->spaceFilter), fn (Builder $query) => $query->where('space_id', (int) $this->spaceFilter))
            ->orderBy('space_id')
            ->orderBy('name')
            ->paginate(self::PER_PAGE);
    }

    public function render(): View
    {
        return view('livewire.manage-resources', [
            'spaces' => $this->spaceOptions(),
            'types' => collect(ResourceType::cases())->mapWithKeys(fn (ResourceType $type) => [$type->value => $type->label()])->all(),
        ]);
    }

    /**
     * Espacios en los que el usuario puede tener recursos: los que gestiona.
     *
     * @return array<int, string>
     */
    private function spaceOptions(): array
    {
        $user = auth()->user();

        return $user instanceof User ? $user->manageableSpaces()->orderBy('name')->pluck('name', 'id')->all() : [];
    }

    /**
     * @return Builder<\App\Models\Resource>
     */
    private function manageableResources(): Builder
    {
        return Resource::query()->whereIn('space_id', $this->user()->manageableSpaces()->select('id'));
    }

    private function findResource(int $resourceId): Resource
    {
        return $this->manageableResources()->with('space')->findOrFail($resourceId);
    }

    /**
     * El recurso que UniqueResourceName tiene que ignorar al editar.
     */
    private function resourceBeingEdited(): ?Resource
    {
        return $this->editingId === null ? null : Resource::query()->find($this->editingId);
    }

    /**
     * Livewire no pasa por el middleware TrimStrings: se valida lo mismo que se va a guardar.
     */
    private function trimText(): void
    {
        $this->name = trim($this->name);
        $this->description = RichText::clean($this->description);
        $this->capacity = trim($this->capacity);
        $this->hourlyRate = trim($this->hourlyRate);
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        return [
            'space_id' => (int) $this->spaceId,
            'name' => $this->name,
            'type' => ResourceType::from($this->type),
            'description' => $this->description === '' ? null : $this->description,
            'capacity' => (int) $this->capacity,
            'hourly_rate' => $this->hourlyRate,
            'active' => $this->active,
        ];
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'spaceId', 'name', 'type', 'description', 'capacity', 'hourlyRate', 'active');
        $this->resetErrorBag();
    }
}
