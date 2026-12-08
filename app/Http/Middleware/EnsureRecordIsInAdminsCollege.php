<?php

namespace App\Http\Middleware;

use App\Models\Concerns\BelongsToCollege;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRecordIsInAdminsCollege
{
    /**
     * A College Administrator only reaches records of their own college: a
     * program, section, faculty member, class, account, room issue or
     * maintenance record of another college is not found (404).
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->isCollegeAdmin()) {
            foreach ($request->route()?->parameters() ?? [] as $record) {
                if ($record instanceof Model && in_array(BelongsToCollege::class, class_uses_recursive($record), true) && ! $record->isVisibleTo($user)) {
                    abort(404);
                }
            }
        }

        return $next($request);
    }
}
