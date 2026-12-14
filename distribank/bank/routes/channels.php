<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// RF-08.4: solo el propietario se suscribe a su canal privado
Broadcast::channel('App.Models.User.{id}', fn (User $user, int $id): bool => $user->id === $id);
