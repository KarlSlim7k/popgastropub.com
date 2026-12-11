<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class McpToken extends Command
{
    protected $signature = 'mcp:token {email : Correo del administrador} {--revoke : Revoca los tokens MCP existentes}';

    protected $description = 'Crea (o revoca) el token de solo lectura mcp:read para el asistente MCP';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->where('role', 'admin')->first();
        if (! $user) {
            $this->error('No existe un usuario admin con ese correo.');

            return self::FAILURE;
        }

        $revocados = $user->tokens()->where('name', 'mcp-consulta')->delete();

        if ($this->option('revoke')) {
            $this->info("Tokens MCP revocados: {$revocados}");

            return self::SUCCESS;
        }

        $token = $user->createToken('mcp-consulta', ['mcp:read'])->plainTextToken;
        $this->info('Token creado (se muestra una sola vez; guárdalo en el conector):');
        $this->line($token);

        return self::SUCCESS;
    }
}
