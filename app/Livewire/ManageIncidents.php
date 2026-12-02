<?php

namespace App\Livewire;

use App\Enums\IncidentStatus;
use App\Enums\RoleName;
use App\Models\Incident;
use App\Models\Resource;
use App\Models\User;
use Carbon\CarbonInterface;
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
 * Incidencias (sprint 6, segundo CRUD Livewire): listar, abrir (crear), gestionar (editar y cambiar
 * de estado) y borrar en la misma pantalla.
 *
 * Quién puede hacer qué lo decide IncidentPolicy en cada acción:
 * - create: abrir una incidencia (todos menos el contable). También es el permiso para entrar.
 * - update: editar y cambiar el estado (el administrador, todas; el responsable, las de sus recursos).
 * - delete: el administrador, cualquiera; el autor, la suya, pero solo mientras sigue abierta (eso,
 *   "cuándo", lo decide este componente, no la policy).
 *
 * Qué cambios de estado son válidos lo decide IncidentStatus::canMoveTo(): Cerrada no se reabre.
 */
#[Title('Incidencias')]
class ManageIncidents extends Component
{
    use WithPagination;

    public const PER_PAGE = 10;

    /** Incidencia que se está editando; null mientras se abre una nueva. El cliente no la puede cambiar. */
    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public bool $showForm = false;

    #[Url(except: '')]
    public string $statusFilter = '';

    /** Solo al abrir: el recurso no se cambia después (la incidencia es de ese recurso). */
    public string $resourceId = '';

    public string $title = '';

    public string $description = '';

    /** Solo al editar: el estado nuevo. */
    public string $status = '';

    public ?string $notice = null;

    public ?string $problem = null;

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $rules = [
            'title' => ['required', 'string', 'min:5', 'max:255'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
        ];

        if ($this->editingId === null) {
            $rules['resourceId'] = ['required', 'integer', Rule::exists('resources', 'id')->where('active', true)];
        } else {
            $rules['status'] = ['required', Rule::in(array_column(IncidentStatus::cases(), 'value'))];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'title.required' => __('El título es obligatorio.'),
            'title.string' => __('El título no es válido.'),
            'title.min' => __('El título debe tener al menos :min caracteres.'),
            'title.max' => __('El título no puede superar los :max caracteres.'),
            'description.required' => __('Describe qué ha pasado.'),
            'description.string' => __('La descripción no es válida.'),
            'description.min' => __('La descripción debe tener al menos :min caracteres.'),
            'description.max' => __('La descripción no puede superar los :max caracteres.'),
            'resourceId.required' => __('Elige el recurso afectado.'),
            'resourceId.integer' => __('El recurso no es válido.'),
            'resourceId.exists' => __('El recurso no existe o no está disponible.'),
            'status.required' => __('Elige un estado.'),
            'status.in' => __('El estado no es válido.'),
        ];
    }

    /**
     * Validación en vivo al salir de cada campo; el filtro vuelve a la página 1.
     */
    public function updated(string $property): void
    {
        if ($property === 'statusFilter') {
            $this->resetPage();

            return;
        }

        if (array_key_exists($property, $this->rules())) {
            $this->validateOnly($property);
        }
    }

    public function create(): void
    {
        Gate::authorize('create', Incident::class);

        $this->resetForm();
        $this->showForm = true;
    }

    /**
     * Abre el formulario de gestión. Se busca entre las incidencias que el usuario ve (404 si no) y
     * la policy decide si puede gestionarla (403 si no).
     */
    public function edit(int $incidentId): void
    {
        $incident = $this->findIncident($incidentId);
        Gate::authorize('update', $incident);

        $this->resetForm();
        $this->editingId = $incident->id;
        $this->title = $incident->title;
        $this->description = $incident->description;
        $this->status = $incident->status->value;
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->notice = null;
        $this->problem = null;
        $this->trimText();

        if ($this->editingId === null) {
            Gate::authorize('create', Incident::class);
            $this->validate();

            // El autor es siempre el usuario con sesión y el estado inicial, "Abierta": no llegan del
            // navegador.
            $this->user()->incidents()->create([
                'resource_id' => (int) $this->resourceId,
                'title' => trim($this->title),
                'description' => trim($this->description),
                'status' => IncidentStatus::Open,
            ]);

            $this->notice = __('Incidencia abierta. El responsable del espacio la verá en su lista.');
            $this->closeForm();

            return;
        }

        // Se recarga y se autoriza otra vez: entre abrir el formulario y guardar pueden pasar cosas.
        $incident = $this->findIncident($this->editingId);
        Gate::authorize('update', $incident);
        $this->validate();

        $status = IncidentStatus::from($this->status);

        if (! $incident->status->canMoveTo($status)) {
            $this->addError('status', __('Una incidencia :from no puede pasar a :to.', [
                'from' => mb_strtolower($incident->status->label()),
                'to' => mb_strtolower($status->label()),
            ]));

            return;
        }

        $incident->update([
            'title' => trim($this->title),
            'description' => trim($this->description),
            'status' => $status,
            'resolved_at' => $this->resolvedAt($incident, $status),
        ]);

        $this->notice = __('Incidencia actualizada.');
        $this->closeForm();
    }

    /**
     * Borra una incidencia. El administrador, cualquiera; el autor solo la retira mientras sigue
     * abierta: cuando alguien ya la está atendiendo, borrarla haría perder ese trabajo.
     */
    public function delete(int $incidentId): void
    {
        $this->notice = null;
        $this->problem = null;

        $incident = $this->findIncident($incidentId);
        Gate::authorize('delete', $incident);

        if (! $this->user()->can('incidents.delete') && $incident->status !== IncidentStatus::Open) {
            $this->problem = __('Solo puedes retirar una incidencia mientras está abierta. Esta ya está :status.', [
                'status' => mb_strtolower($incident->status->label()),
            ]);

            return;
        }

        $incident->delete();

        if ($this->editingId === $incident->id) {
            $this->closeForm();
        }

        $this->notice = __('Incidencia «:title» borrada.', ['title' => $incident->title]);
    }

    public function closeForm(): void
    {
        $this->resetForm();
        $this->showForm = false;
        unset($this->incidents);
    }

    /**
     * Las incidencias que ve el usuario, con el filtro de estado, de la más reciente a la más antigua.
     *
     * @return LengthAwarePaginator<int, Incident>
     */
    #[Computed]
    public function incidents(): LengthAwarePaginator
    {
        $filter = IncidentStatus::tryFrom($this->statusFilter);

        return $this->visibleIncidents()
            ->with(['resource.space', 'user'])
            ->when($filter !== null, fn ($query) => $query->where('status', $filter))
            ->latest()
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);
    }

    public function render(): View
    {
        return view('livewire.manage-incidents', [
            'statuses' => $this->statusOptions(IncidentStatus::cases()),
            'resources' => $this->showForm && $this->editingId === null ? $this->resourceOptions() : [],
            'nextStatuses' => $this->editingId !== null ? $this->editableStatuses() : [],
        ]);
    }

    /**
     * Las mismas reglas que IncidentPolicy::view, como consulta: administrador y recepción ven todas;
     * el responsable, las suyas y las de los recursos de sus espacios; el resto, solo las suyas.
     *
     * @return Builder<Incident>
     */
    private function visibleIncidents(): Builder
    {
        $user = $this->user();
        $query = Incident::query();

        if ($user->hasAnyRole([RoleName::Admin, RoleName::Reception])) {
            return $query;
        }

        if ($user->hasRole(RoleName::SpaceManager)) {
            // Agrupado: sin el where(fn …), el orWhereHas saltaría el filtro por autor.
            return $query->where(fn ($query) => $query
                ->where('user_id', $user->id)
                ->orWhereHas('resource.space', fn ($space) => $space->where('manager_id', $user->id)));
        }

        return $query->where('user_id', $user->id);
    }

    private function findIncident(int $incidentId): Incident
    {
        return $this->visibleIncidents()->with('resource.space')->findOrFail($incidentId);
    }

    /**
     * Fecha de resolución: se pone al pasar a Resuelta, se quita si vuelve a abrirse y se mantiene al
     * cerrarla.
     */
    private function resolvedAt(Incident $incident, IncidentStatus $status): ?CarbonInterface
    {
        return match ($status) {
            IncidentStatus::Resolved => $incident->status === IncidentStatus::Resolved ? $incident->resolved_at : now(),
            IncidentStatus::Closed => $incident->resolved_at,
            default => null,
        };
    }

    /**
     * Estados que se ofrecen al editar: el actual y a los que puede pasar.
     *
     * @return array<string, string>
     */
    private function editableStatuses(): array
    {
        // value() ya devuelve el enum: el cast de 'status' del modelo se aplica también aquí.
        $current = Incident::query()->whereKey($this->editingId)->value('status');

        if (! $current instanceof IncidentStatus) {
            return [];
        }

        return $this->statusOptions([$current, ...$current->nextStatuses()]);
    }

    /**
     * @param  array<IncidentStatus>  $statuses
     * @return array<string, string>
     */
    private function statusOptions(array $statuses): array
    {
        $options = [];

        foreach ($statuses as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }

    /**
     * Recursos activos con su espacio: "Planta Baja · Sala 1".
     *
     * @return array<int, string>
     */
    private function resourceOptions(): array
    {
        return Resource::query()
            ->active()
            ->with('space')
            ->orderBy('space_id')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Resource $resource) => [$resource->id => $resource->space->name.' · '.$resource->name])
            ->all();
    }

    /**
     * Auditoría de validación (sprint 6, parte 7): se valida lo mismo que se guarda. Livewire no pasa
     * por el middleware TrimStrings, así que sin esto "   Mal  " cumpliría min:5 y se guardaría "Mal".
     */
    private function trimText(): void
    {
        $this->title = trim($this->title);
        $this->description = trim($this->description);
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'resourceId', 'title', 'description', 'status');
        $this->resetErrorBag();
    }
}
