<?php

namespace App\Livewire\Concerns;

use App\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\App;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;

/**
 * Cambio de idioma en vivo (A6). resources/js/locale.js guarda el idioma nuevo y lanza el evento
 * "locale-changed"; cada componente vuelve a pintarse en ese idioma sin perder lo que hay escrito.
 */
trait WithLiveLocale
{
    #[On('locale-changed')]
    public function changeLocale(): void
    {
        // Livewire recuerda en cada componente el idioma con el que se pintó y lo repone en cada
        // petición, por encima del middleware. Hay que cambiarlo aquí para que recuerde el nuevo.
        App::setLocale(SetLocale::current());

        // Los avisos ya estaban traducidos al idioma anterior y no se pueden volver a traducir.
        $this->notice = null;
        $this->problem = null;

        $this->translateErrors();
    }

    /**
     * Los errores son textos ya traducidos: se vuelven a validar solo los campos que tenían uno.
     */
    private function translateErrors(): void
    {
        $fields = array_keys($this->getErrorBag()->messages());
        $errors = new MessageBag;
        $this->resetErrorBag();

        foreach ($fields as $field) {
            try {
                $this->validateOnly($field);
            } catch (ValidationException $exception) {
                $errors->merge($exception->validator->errors());
            }
        }

        $this->setErrorBag($errors);
    }
}
