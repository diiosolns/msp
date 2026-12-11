<?php
namespace App\Http\Requests\Clients;
class UpdateClientRequest extends StoreClientRequest
{
    protected string $permission = 'clients.update';
}
