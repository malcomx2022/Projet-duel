<?php

use Illuminate\Support\Facades\Route;

// Le backend ne sert que l'API et l'administration : la racine mène au panneau.
Route::redirect('/', '/admin');
