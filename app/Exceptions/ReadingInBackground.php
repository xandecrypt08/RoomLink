<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\RedirectResponse;

/**
 * An import's file is being read in the background: the user is sent to the
 * reading page. Not a RuntimeException, which imports catch as "this file
 * couldn't be read".
 */
class ReadingInBackground extends Exception implements Responsable
{
    public function __construct(private string $reading)
    {
        parent::__construct('The file is being read in the background.');
    }

    public function toResponse($request): RedirectResponse
    {
        return redirect()->route('documents.reading', $this->reading);
    }
}
