<?php

namespace App\Livewire;

use App\Enums\BookingStatus;
use App\Enums\RoleName;
use App\Livewire\Concerns\WithCurrentUser;
use App\Livewire\Concerns\WithLiveLocale;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Usuarios y roles (sprint 7, cuarto CRUD Livewire; CU-11): listar con filtros, crear, editar, cambiar
 * de rol, dar de baja (borrado lógico) y recuperar.
 *
 * No hay UserPolicy porque aquí nada depende de qué usuario sea: basta con el permiso.
 * - users.view-any: consultar el listado (recepción y administrador). Es la entrada de la ruta.
 * - users.manage: todo lo demás (solo el administrador). Se comprueba en cada acción.
 *
 * Lo que sí depende del registro son las reglas que evitan dejar datos colgados, y dan un mensaje:
 * nadie se da de baja ni se quita el rol a sí mismo, un responsable con espacios no se queda sin
 * serlo y quien tiene reservas por delante no se da de baja hasta cancelarlas.
 */
#[Title('Usuarios')]
class ManageUsers extends Component
{
    use WithCurrentUser, WithLiveLocale, WithPagination;

    public const PER_PAGE = 15;

    /** Usuario que se está editando; null mientras se crea uno. El cliente no lo puede cambiar. */
    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public bool $showForm = false;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $roleFilter = '';

    /** Ver los usuarios dados de baja en vez de los activos. */
    #[Url(except: false)]
    public bool $trashed = false;

    public string $name = '';

    public string $email = '';

    public string $role = '';

    public string $locale = 'es';

    /** Obligatoria al crear; al editar, vacía significa "no la cambies". */
    public string $password = '';

    public string $passwordConfirmation = '';

    public ?string $notice = null;

    public ?string $problem = null;

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // El índice único de users.email también cuenta a los usuarios dados de baja.
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->editingId)],
            'role' => ['required', Rule::enum(RoleName::class)],
            'locale' => ['required', Rule::in(array_keys(config()->array('app.available_locales')))],
            'password' => [
                $this->editingId === null ? 'required' : 'nullable',
                'string',
                'confirmed:passwordConfirmation',
                Password::defaults(),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        $messages = [
            'name.required' => __('El nombre es obligatorio.'),
            'name.string' => __('El nombre no es válido.'),
            'name.max' => __('El nombre no puede superar los :max caracteres.'),
            'email.required' => __('El correo electrónico es obligatorio.'),
            'email.string' => __('El correo electrónico no es válido.'),
            'email.email' => __('El correo electrónico no es válido.'),
            'email.max' => __('El correo electrónico no puede superar los :max caracteres.'),
            'email.unique' => __('Ya existe una cuenta con este correo electrónico.'),
            'role.required' => __('Elige un rol.'),
            'role.enum' => __('El rol no es válido.'),
            'locale.required' => __('Elige un idioma.'),
            'locale.in' => __('El idioma no es válido.'),
            'password.string' => __('La contraseña no es válida.'),
            'password.confirmed' => __('La confirmación de la contraseña no coincide.'),
            'password.min' => __('La contraseña debe tener al menos :min caracteres.'),
        ];

        return $this->editingId === null
            ? [...$messages, 'password.required' => __('La contraseña es obligatoria.')]
            : $messages;
    }

    /**
     * Validación en vivo al salir de cada campo. La contraseña se valida solo al guardar: hasta
     * escribir la confirmación daría siempre error.
     */
    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'roleFilter', 'trashed'], true)) {
            $this->resetPage();

            return;
        }

        if (in_array($property, ['name', 'email', 'role', 'locale'], true)) {
            $this->normalizeText();
            $this->validateOnly($property);
        }
    }

    public function create(): void
    {
        Gate::authorize('users.manage');

        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $userId): void
    {
        Gate::authorize('users.manage');
        $user = User::query()->findOrFail($userId);

        $this->resetForm();
        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->role = (string) $user->getRoleNames()->first();
        $this->locale = $user->locale;
        $this->showForm = true;
    }

    public function save(): void
    {
        Gate::authorize('users.manage');

        $this->notice = null;
        $this->problem = null;
        $this->normalizeText();

        $user = $this->editingId === null ? new User : User::query()->findOrFail($this->editingId);
        $this->validate();
        $role = RoleName::from($this->role);

        if ($user->exists && ! $this->canChangeRole($user, $role)) {
            return;
        }

        // Usuario y rol juntos o nada, igual que en el registro.
        DB::transaction(function () use ($user, $role): void {
            $user->fill([
                'name' => $this->name,
                'email' => $this->email,
                'locale' => $this->locale,
                ...($this->password === '' ? [] : ['password' => $this->password]),
            ])->save();

            $user->syncRoles($role);
        });

        $this->notice = $this->editingId === null ? __('Usuario creado.') : __('Usuario actualizado.');
        $this->closeForm();
    }

    /**
     * Baja lógica (SoftDeletes): el usuario deja de poder entrar, pero sus reservas, facturas e
     * incidencias se conservan.
     */
    public function delete(int $userId): void
    {
        Gate::authorize('users.manage');

        $this->notice = null;
        $this->problem = null;
        $user = User::query()->findOrFail($userId);

        $this->problem = $this->whyNotDeletable($user);

        if ($this->problem !== null) {
            return;
        }

        $user->delete();

        if ($this->editingId === $user->id) {
            $this->closeForm();
        }

        unset($this->users);
        $this->notice = __('«:name» está dado de baja.', ['name' => $user->name]);
    }

    /**
     * Deshace la baja: el usuario vuelve con su rol, su contraseña y su historial.
     */
    public function restore(int $userId): void
    {
        Gate::authorize('users.manage');

        $this->problem = null;
        $user = User::onlyTrashed()->findOrFail($userId);
        $user->restore();

        unset($this->users);
        $this->notice = __('«:name» vuelve a estar activo.', ['name' => $user->name]);
    }

    public function closeForm(): void
    {
        $this->resetForm();
        $this->showForm = false;
        unset($this->users);
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        $search = trim($this->search);
        $role = RoleName::tryFrom($this->roleFilter);

        return ($this->trashed ? User::onlyTrashed() : User::query())
            ->with('roles')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('name', "%{$search}%")
                ->orWhereLike('email', "%{$search}%")))
            ->when($role !== null, fn (Builder $query) => $query->whereHas('roles', fn (Builder $roles) => $roles->where('name', $role)))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE);
    }

    public function render(): View
    {
        return view('livewire.manage-users', [
            'roles' => collect(RoleName::cases())->mapWithKeys(fn (RoleName $role) => [$role->value => $role->label()])->all(),
            'locales' => config()->array('app.available_locales'),
            'canManage' => $this->user()->can('users.manage'),
        ]);
    }

    /**
     * Un cambio de rol que dejaría la aplicación mal se rechaza con el motivo debajo del campo.
     */
    private function canChangeRole(User $user, RoleName $role): bool
    {
        if ($user->hasRole($role)) {
            return true;
        }

        if ($user->is($this->user())) {
            $this->addError('role', __('No puedes cambiar tu propio rol.'));

            return false;
        }

        if ($user->hasRole(RoleName::SpaceManager) && $user->managedSpaces()->exists()) {
            $this->addError('role', __('Es responsable de algún espacio: no se le puede cambiar el rol.'));

            return false;
        }

        return true;
    }

    private function whyNotDeletable(User $user): ?string
    {
        if ($user->is($this->user())) {
            return __('No puedes darte de baja a ti mismo.');
        }

        if ($user->managedSpaces()->exists()) {
            return __('No se puede dar de baja a «:name»: es responsable de algún espacio.', ['name' => $user->name]);
        }

        // Pendientes o confirmadas de hoy en adelante: ocupan franjas que nadie iba a usar.
        $bookings = $user->bookings()
            ->upcoming()
            ->whereIn('status', [BookingStatus::PendingPayment, BookingStatus::Confirmed])
            ->count();

        return $bookings === 0 ? null : trans_choice(
            '{1} No se puede dar de baja a «:name»: tiene 1 reserva por delante. Cancélala antes.|[2,*] No se puede dar de baja a «:name»: tiene :count reservas por delante. Cancélalas antes.',
            $bookings,
            ['name' => $user->name],
        );
    }

    /**
     * Livewire no pasa por TrimStrings, y el correo se guarda siempre en minúsculas (como en el
     * registro): se valida lo mismo que se va a guardar.
     */
    private function normalizeText(): void
    {
        $this->name = trim($this->name);
        $this->email = Str::lower(trim($this->email));
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'name', 'email', 'role', 'locale', 'password', 'passwordConfirmation');
        $this->resetErrorBag();
    }
}
