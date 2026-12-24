<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use EduKSX\Core\OrganizationContext;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Organisation des angemeldeten Kontos für jede Abfrage setzen (Mandantentrennung in FollowsSignRules). */
final class UseOrganization
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        OrganizationContext::set($user instanceof User ? $user->organization_id : (string) config('sign.organization_id'));

        return $next($request);
    }
}
