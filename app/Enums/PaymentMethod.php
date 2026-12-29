<?php

namespace App\Enums;

/**
 * Un pagamento misto sono due righe, una per metodo.
 */
enum PaymentMethod: string
{
    case Cash = 'contanti';
    /** Si fa sul POS, che non è collegato, e si registra a mano. */
    case Card = 'carta';
}
