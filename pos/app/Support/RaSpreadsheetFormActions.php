<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

trait RaSpreadsheetFormActions
{
    abstract protected function fileIndexUrl(Request $request): string;

    public function callAction($method, $parameters)
    {
        try {
            return $this->{$method}(...array_values($parameters));
        } catch (ValidationException $error) {
            if (request()->expectsJson()) throw $error;
            // Return to a GET page without flashing a potentially large workbook token to the session.
            return redirect()->to($this->fileIndexUrl(request()))->withErrors($error->errors());
        }
    }
}
