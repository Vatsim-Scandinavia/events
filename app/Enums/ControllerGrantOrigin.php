<?php

namespace App\Enums;

/**
 * Whether stored Controller Access is automatic, given by the Integration feature that decides it, or
 * manual, given by a User with permission. The feature only ever changes automatic Controller
 * Access; manual Controller Access is never touched by it.
 */
enum ControllerGrantOrigin: string
{
    case Source = 'source';
    case Hand = 'hand';
}
