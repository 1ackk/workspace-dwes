<?php

use App\Contracts\MessageChannel;
use App\Enums\IncidentStatus;
use App\Enums\RoleName;
use App\Jobs\SendBookingConfirmedMailJob;
use App\Jobs\SendBookingConfirmedTelegramJob;
use App\Livewire\ManageIncidents;
use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

/**
 * Sprint 6, versión bilingüe: la aplicación está escrita en español (los textos de __() son la clave)
 * y lang/en.json la traduce al inglés. Se elige el idioma en el menú; el usuario con sesión lo guarda
 * en su perfil y sus correos y avisos de Telegram le llegan en ese idioma.
 */
beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleSeeder::class);
});

/**
 * Textos traducibles del código: el primer argumento literal de __(), trans_choice() y @lang en
 * app/ y resources/views, con los archivos donde aparece cada uno.
 *
 * @return array<string, list<string>>
 */
function translationKeys(): array
{
    $pattern = '/(?:__|trans_choice|@lang)\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")/s';
    $keys = [];

    foreach ([...File::allFiles(app_path()), ...File::allFiles(resource_path('views'))] as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        preg_match_all($pattern, $file->getContents(), $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        foreach ($matches as $match) {
            $key = $match[1] !== null ? str_replace("\\'", "'", $match[1]) : stripslashes((string) $match[2]);
            $keys[$key][] = $file->getRelativePathname();
        }
    }

    return $keys;
}

/**
 * @return array<string, string>
 */
function englishTranslations(): array
{
    return json_decode(File::get(lang_path('en.json')), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * Los marcadores (:name, :count…) de un texto, ordenados y sin repetir.
 *
 * @return list<string>
 */
function placeholdersOf(string $text): array
{
    preg_match_all('/:[a-z_]+/', $text, $matches);
    $placeholders = array_values(array_unique($matches[0]));
    sort($placeholders);

    return $placeholders;
}

/**
 * Claves de un archivo de idioma, con las anidadas como "between.string".
 *
 * @param  array<string, mixed>  $lines
 * @return list<string>
 */
function languageLineKeys(array $lines, string $prefix = ''): array
{
    $keys = [];

    foreach ($lines as $key => $value) {
        $keys = [...$keys, ...(is_array($value) ? languageLineKeys($value, $prefix.$key.'.') : [$prefix.$key])];
    }

    return $keys;
}

describe('translation files', function () {
    test('every text of the application has its English translation', function () {
        $missing = array_diff_key(translationKeys(), englishTranslations());

        expect(array_map(fn (array $files) => $files[0], $missing))->toBe([]);
    });

    test('en.json has no texts that the application no longer uses', function () {
        expect(array_keys(array_diff_key(englishTranslations(), translationKeys())))->toBe([]);
    });

    test('the English texts keep the placeholders and the plural forms', function () {
        foreach (englishTranslations() as $spanish => $english) {
            expect($english)->not->toBe('', "Empty translation for: {$spanish}")
                ->and(placeholdersOf($english))->toBe(placeholdersOf($spanish), "Placeholders differ in: {$spanish}")
                ->and(substr_count($english, '|'))->toBe(substr_count($spanish, '|'), "Plural forms differ in: {$spanish}");
        }
    });

    test('the Spanish validation file has every rule of Laravel', function () {
        $laravel = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
        $spanish = require lang_path('es/validation.php');
        unset($laravel['custom'], $laravel['attributes'], $spanish['custom'], $spanish['attributes']);

        expect(array_diff(languageLineKeys($laravel), languageLineKeys($spanish)))->toBe([]);
    });

    test('a translated text with a plural uses the right form in both languages', function () {
        $message = '{1} :count día|[2,*] :count días';

        expect(trans_choice($message, 3))->toBe('3 días')
            ->and(App::withLocale('en', fn () => trans_choice($message, 1)))->toBe('1 day');
    });
});

describe('choosing the language', function () {
    test('Spanish is the default language', function () {
        expect(config('app.locale'))->toBe('es');

        $this->get('/')
            ->assertOk()
            ->assertSee('<html lang="es">', false)
            ->assertSee('Reserva puestos, salas y equipos de tu espacio de coworking.');
    });

    test('a guest switches to English and the choice stays in the session', function () {
        $this->from('/')
            ->post(route('locale.update'), ['locale' => 'en'])
            ->assertRedirect('/')
            ->assertSessionHas('locale', 'en');

        $this->get('/')
            ->assertSee('<html lang="en">', false)
            ->assertSee('Book desks, rooms and equipment in your coworking space.')
            ->assertDontSee('Reserva puestos');
    });

    test('a logged in user keeps the language in the profile', function () {
        $user = userWithRole(RoleName::Member);

        $this->actingAs($user)
            ->from(route('dashboard'))
            ->post(route('locale.update'), ['locale' => 'en'])
            ->assertRedirect(route('dashboard'));

        expect($user->fresh()?->locale)->toBe('en');
    });

    test('the language of the profile wins over the one of the session', function () {
        $user = userWithRole(RoleName::Member);
        $user->update(['locale' => 'en']);

        $this->actingAs($user)
            ->withSession(['locale' => 'es'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('My bookings')
            ->assertDontSee('Mis reservas');
    });

    test('rejects a language that is not available', function (mixed $locale) {
        $this->from('/')
            ->post(route('locale.update'), ['locale' => $locale])
            ->assertRedirect('/')
            ->assertSessionHasErrors('locale')
            ->assertSessionMissing('locale');
    })->with([
        'no disponible' => 'fr',
        'vacío' => '',
        'lista' => [['en']],
    ]);

    test('an unknown language in the profile falls back to the default one', function () {
        $user = userWithRole(RoleName::Member);
        $user->forceFill(['locale' => 'xx'])->save();

        $this->actingAs($user)->get(route('dashboard'))->assertSee('<html lang="es">', false);
    });

    test('a new account keeps the language in which it was created', function () {
        $this->withSession(['locale' => 'en'])
            ->post(route('register'), [
                'name' => 'Ann',
                'email' => 'ann@workspace.test',
                'password' => 'secreto-de-prueba',
                'password_confirmation' => 'secreto-de-prueba',
            ])
            ->assertRedirect(route('dashboard'));

        expect(User::query()->where('email', 'ann@workspace.test')->value('locale'))->toBe('en');
    });

    test('the menu has a button for each language and marks the current one', function () {
        $this->withSession(['locale' => 'en'])
            ->get('/')
            ->assertSee(route('locale.update'), false)
            ->assertSee('value="es"', false)
            ->assertSee('value="en"', false)
            ->assertSeeInOrder(['value="es"', 'value="en"', 'aria-current="true"'], false);
    });
});

describe('translated screens', function () {
    test('a Livewire screen is shown in the language of the user', function () {
        $user = userWithRole(RoleName::Member);
        $user->update(['locale' => 'en']);

        $this->actingAs($user)
            ->get(route('incidents.index'))
            ->assertOk()
            ->assertSee('New incident')
            ->assertDontSee('Nueva incidencia');
    });

    test('the validation messages of a Livewire component are translated', function () {
        $user = userWithRole(RoleName::Member);
        $user->update(['locale' => 'en']);
        App::setLocale('en');

        $component = Livewire::actingAs($user)
            ->test(ManageIncidents::class)
            ->call('create')
            ->set('title', 'abc')
            ->call('save')
            ->assertHasErrors(['title', 'description', 'resourceId']);

        expect($component->errors()->first('title'))->toBe('The title must be at least 5 characters.')
            ->and($component->errors()->first('description'))->toBe('Describe what happened.');
    });

    test('the labels of the enums are translated', function () {
        expect(IncidentStatus::InProgress->label())->toBe('En curso')
            ->and(App::withLocale('en', fn () => IncidentStatus::InProgress->label()))->toBe('In progress');
    });

    test('a validation rule without its own message uses the Spanish file', function () {
        $validator = validator(['email' => 'no-es-un-correo'], ['email' => 'email']);

        expect($validator->errors()->first('email'))->toBe('El campo correo electrónico debe ser un correo electrónico válido.');
    });
});

describe('messages sent to the user', function () {
    test('the confirmation mail goes out in the language of the recipient', function () {
        Mail::fake();
        $user = userWithRole(RoleName::Member);
        $user->update(['locale' => 'en']);
        $booking = Booking::factory()->for($user, 'user')->confirmed()->create();

        (new SendBookingConfirmedMailJob($booking))->handle();

        Mail::assertSent(BookingConfirmedMail::class, function (BookingConfirmedMail $mail): bool {
            $html = $mail->render();

            return $mail->locale === 'en'
                && str_contains($html, 'Booking confirmed')
                && ! str_contains($html, 'Reserva confirmada');
        });
    });

    test('the Telegram message goes out in the language of the recipient', function () {
        $user = userWithRole(RoleName::Member);
        $user->forceFill(['locale' => 'en', 'telegram_chat_id' => '100000001'])->save();
        $booking = Booking::factory()->for($user, 'user')->confirmed()->create(['total' => '24.00']);

        $channel = new class implements MessageChannel
        {
            /** @var list<string> */
            public array $sent = [];

            public function send(string $recipient, string $message): void
            {
                $this->sent[] = $message;
            }
        };

        (new SendBookingConfirmedTelegramJob($booking))->handle($channel);

        expect($channel->sent)->toHaveCount(1)
            ->and($channel->sent[0])->toStartWith(config('app.name').': booking confirmed.')
            ->and($channel->sent[0])->toContain('Total: 24,00 €')
            ->and(App::getLocale())->toBe('es');
    });
});
