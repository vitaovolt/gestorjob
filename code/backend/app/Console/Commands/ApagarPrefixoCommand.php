<?php

namespace App\Console\Commands;

use App\Models\Cliente;
use App\Models\LogAcao;
use App\Models\Servico;
use App\Models\Tarefa;
use Illuminate\Console\Command;

class ApagarPrefixoCommand extends Command
{
    protected $signature = 'gestor:apagar-prefixo {prefixo} {--confirmar : Apaga tarefas, clientes e serviços cujo nome começa com o prefixo}';

    protected $description = 'Apaga só os cadastros de teste marcados por um prefixo, mesmo com hora apontada.';

    public function handle(): int
    {
        $prefixo = (string) $this->argument('prefixo');
        if (mb_strlen($prefixo) < 3) {
            $this->error('O prefixo precisa ter pelo menos 3 caracteres.');

            return self::FAILURE;
        }

        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $prefixo).'%';
        $tarefas = Tarefa::withoutGlobalScopes()->where('titulo', 'like', $like)->orderBy('id')->get();
        $servicos = Servico::withoutGlobalScopes()->where('nome', 'like', $like)->orderBy('id')->get();
        $clientes = Cliente::withoutGlobalScopes()->where('nome_fantasia', 'like', $like)->orderBy('id')->get();

        if (! $this->option('confirmar')) {
            $this->warn("Tarefas: {$tarefas->count()}. Serviços: {$servicos->count()}. Clientes: {$clientes->count()}. Nada foi apagado. Rode de novo com --confirmar.");

            return self::SUCCESS;
        }

        foreach ($tarefas as $tarefa) {
            $tarefa->delete();
        }

        $servicosApagados = 0;
        foreach ($servicos as $servico) {
            if ($servico->tarefas()->exists()) {
                continue;
            }
            $servico->delete();
            $servicosApagados++;
        }

        $clientesApagados = 0;
        foreach ($clientes as $cliente) {
            if ($cliente->tarefas()->exists()) {
                continue;
            }
            $cliente->delete();
            $clientesApagados++;
        }

        LogAcao::query()->create([
            'user_nome' => 'sistema',
            'acao' => 'teste.apagar_prefixo',
            'descricao' => "Limpeza do prefixo {$prefixo}.",
            'payload' => [
                'prefixo' => $prefixo,
                'tarefas' => $tarefas->count(),
                'servicos' => $servicosApagados,
                'clientes' => $clientesApagados,
            ],
            'created_at' => now(),
        ]);

        $this->info("Apagadas: {$tarefas->count()} tarefa(s), {$servicosApagados} serviço(s), {$clientesApagados} cliente(s).");

        return self::SUCCESS;
    }
}
