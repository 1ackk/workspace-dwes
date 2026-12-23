<?php

/**
 * Sprint 7, interfaz bilingüe completa. LocalizationTest comprueba los archivos de idioma y el
 * selector; aquí se comprueba el resultado: todas las pantallas, por rol, sin nada en español cuando el
 * usuario ha elegido inglés, y ningún texto escrito en una vista sin pasar por __().
 */

use App\Enums\BookingStatus;
use App\Enums\RoleName;
use App\Livewire\ManageBookings;
use App\Livewire\ManageIncidents;
use App\Livewire\ManageResources;
use App\Livewire\ManageSpaces;
use App\Livewire\ManageUsers;
use App\Models\Booking;
use App\Models\Incident;
use App\Models\Invoice;
use App\Models\Resource;
use App\Models\Space;
use App\Models\User;
use App\Services\Incidents\IncidentReport;
use App\Services\Occupancy\OccupancyReport;
use App\Services\Summary\SpaceSummary;
use App\Support\Format;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleSeeder::class);
});

/**
 * Los textos visibles de un HTML: el contenido de las etiquetas y los atributos que lee una persona.
 *
 * @return list<string>
 */
function visibleTexts(string $html): array
{
    $html = (string) preg_replace('/<(script|style)\b.*?<\/\1>|<!--.*?-->/si', '', $html);
    preg_match_all('/(?:title|placeholder|aria-label|alt|wire:confirm)="([^"]*)"/', $html, $attributes);
    $texts = [...$attributes[1], ...(preg_split('/<[^>]*>/', $html) ?: [])];
    $texts = array_map(fn (string $text) => trim((string) preg_replace('/\s+/', ' ', html_entity_decode($text, ENT_QUOTES))), $texts);

    return array_values(array_unique(array_filter($texts, fn (string $text) => $text !== '')));
}

/**
 * Los textos visibles que coinciden con uno español que tiene otra traducción al inglés.
 *
 * @return list<string>
 */
function untranslatedTexts(string $html): array
{
    static $patterns = null;

    // "Hola, :name:" → /^Hola, .+:$/. Los plurales aportan cada una de sus formas.
    $patterns ??= collect(json_decode(File::get(lang_path('en.json')), true))
        ->reject(fn (string $english, string $spanish) => $english === $spanish)
        ->keys()
        ->flatMap(fn (string $spanish) => preg_split('/\|?[{\[][\d,*]+[}\]] /', $spanish, flags: PREG_SPLIT_NO_EMPTY) ?: [])
        // "Total: :total €" y parecidos se leen igual en los dos idiomas salvo por los datos.
        ->map(fn (string $spanish) => '/^'.preg_replace('/:[a-z_]+/', '.+', preg_quote($spanish, '/')).'$/u')
        ->implode('|||');

    return array_values(array_filter(
        visibleTexts($html),
        fn (string $text) => collect(explode('|||', $patterns))->contains(fn (string $pattern) => preg_match($pattern, $text) === 1),
    ));
}

function englishUser(RoleName $role): User
{
    $user = userWithRole($role);
    $user->update(['name' => 'Jane '.ucfirst($role->name), 'locale' => 'en']);

    return $user->fresh();
}

/**
 * Datos con nombres en inglés, para que lo que quede en español solo pueda ser de la interfaz.
 */
function englishData(User $owner, ?User $manager = null): Booking
{
    $space = Space::factory()->create(['name' => 'Ground floor', 'manager_id' => $manager?->id]);
    $resource = Resource::factory()->for($space)->create(['name' => 'Blue desk']);
    $start = now()->addDays(10)->setTime(10, 0);

    $booking = Booking::factory()->confirmed()->for($owner, 'user')->withSlot($resource, $start, $start->addHour())->create();
    Booking::factory()->for($owner, 'user')->withSlot($resource, $start->addDay(), $start->addDay()->addHour())
        ->create(['status' => BookingStatus::PendingPayment, 'expires_at' => now()->addMinutes(10)]);
    Incident::factory()->for($resource)->for($owner)->create(['title' => 'Broken lamp']);
    Invoice::factory()->for($owner)->create();

    return $booking;
}

test('the detector works: it finds Spanish texts on a page in Spanish', function () {
    $user = userWithRole(RoleName::Member);

    expect(untranslatedTexts($this->actingAs($user)->get(route('my-bookings.index'))->getContent()))
        ->toContain('Mis reservas', 'Cerrar sesión', 'Cargando…');
});

test('every page a role can open is in English', function (RoleName $role) {
    $user = englishUser($role);
    $booking = englishData($user, $user);
    $parameters = ['booking' => $booking, 'incident' => Incident::query()->firstOrFail(), 'invoice' => Invoice::query()->firstOrFail()];
    $visited = [];

    foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
        $isPage = in_array('GET', $route->methods(), true)
            && in_array('web', $route->gatherMiddleware(), true)
            && ! str_ends_with($name, '.pdf')
            && ! str_contains($name, 'export')
            && $name !== 'incidents.attachment'
            && ! str_starts_with($name, 'livewire')
            && ! str_starts_with($name, 'default-livewire')
            && ! str_starts_with($name, 'storage');

        if (! $isPage) {
            continue;
        }

        $response = $this->actingAs($user)->get(route($name, array_intersect_key($parameters, array_flip($route->parameterNames()))));

        if ($response->status() !== 200) {
            // Login y registro redirigen con sesión, y lo que no es de este rol da 403.
            expect($response->status())->toBeIn([302, 403], $name);

            continue;
        }

        $visited[] = $name;
        expect(untranslatedTexts((string) $response->getContent()))->toBe([], "Spanish text in {$name}");
    }

    expect(count($visited))->toBeGreaterThanOrEqual(6);
})->with(RoleName::cases());

test('the guest pages are in English', function (string $route) {
    $html = $this->withSession(['locale' => 'en'])->get(route($route))->assertOk()->getContent();

    expect(untranslatedTexts((string) $html))->toBe([]);
})->with(['home', 'login', 'register']);

test('the open form of every CRUD is in English, errors included', function (string $component) {
    $admin = englishUser(RoleName::Admin);
    englishData($admin, $admin);
    App::setLocale('en');

    $html = Livewire::actingAs($admin)->test($component)->call('create')->call('save')->html();

    expect(untranslatedTexts($html))->toBe([])
        ->and($html)->toContain('text-red-600');
})->with([ManageBookings::class, ManageIncidents::class, ManageResources::class, ManageSpaces::class, ManageUsers::class]);

test('the three reports are in English', function (string $view, string $service) {
    $admin = englishUser(RoleName::Admin);
    englishData($admin, $admin);
    App::setLocale('en');

    $html = view($view, [
        'report' => $service::build($admin, now()->subDays(2), now()->addDays(12)),
        'space' => null,
        'user' => $admin,
        'generatedAt' => now(),
    ])->render();

    expect(untranslatedTexts($html))->toBe([]);
})->with([
    ['pdf.occupancy', OccupancyReport::class],
    ['pdf.incidents', IncidentReport::class],
    ['pdf.summary', SpaceSummary::class],
]);

test('no view has a text written outside __()', function () {
    $found = [];

    foreach (File::allFiles(resource_path('views')) as $file) {
        $blade = $file->getContents();
        // Fuera lo que no se ve o ya pasa por PHP: comentarios, bloques, {{ }}, estilos y directivas.
        $blade = preg_replace([
            '/\{\{--.*?--\}\}/s',
            '/@php\b(?!\s*\().*?@endphp/s',
            '/<style\b.*?<\/style>/s',
            '/\{\{.*?\}\}|\{!!.*?!!\}/s',
            '/@\w+\s*(\((?:[^()]|(?1))*\))?/',
        ], ' ', $blade);

        preg_match_all('/\s(?:title|placeholder|aria-label|alt|label)="([^"]*\p{L}{3,}[^"]*)"/u', (string) $blade, $attributes);

        // Etiquetas, con atributos que pueden llevar "=>" o "->" entre comillas.
        $text = preg_replace('/<\/?[a-z!][^\s>]*(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>/i', ' ', (string) $blade);
        preg_match_all('/\p{L}{3,}/u', (string) $text, $words);

        foreach ([...$attributes[1], ...$words[0]] as $literal) {
            $found[] = $file->getRelativePathname().': '.$literal;
        }
    }

    expect($found)->toBe([]);
});

test('numbers follow the language', function () {
    expect(Format::money('1234.5'))->toBe('1.234,50 €')
        ->and(Format::number(12.345, 1))->toBe('12,3');

    App::setLocale('en');

    expect(Format::money('1234.5'))->toBe('1,234.50 €')
        ->and(Format::number(12.345, 1))->toBe('12.3');
});
