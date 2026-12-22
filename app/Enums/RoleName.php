<?php

namespace App\Enums;

enum RoleName: string
{
    case Member = 'usuario';
    case Reception = 'recepción';
    case SpaceManager = 'responsable de espacio';
    case Accountant = 'contable';
    case Admin = 'administrador';

    /**
     * Nombre para mostrar, traducido. El valor es el nombre del rol en la base de datos y no cambia.
     */
    public function label(): string
    {
        return match ($this) {
            self::Member => __('Usuario'),
            self::Reception => __('Recepción'),
            self::SpaceManager => __('Responsable de espacio'),
            self::Accountant => __('Contable'),
            self::Admin => __('Administrador'),
        };
    }
}
