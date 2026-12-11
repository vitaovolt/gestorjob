<?php

namespace App\Console\Commands;

use App\Models\LogAcao;
use App\Models\Tarefa;
use Illuminate\Console\Command;

class ApagarTarefasCommand extends Command
{
    protected $signature = 'gestor:apagar-tarefas {--confirmar : Apaga todas as tarefas depois do backup}';

    protected $description = 'Apaga todas as tarefas. Sem --confirmar, só mostra a quantidade.';

    public function handle(): int
    {
        $total = Tarefa::withoutGlobalScopes()->count();

        if (! $this->option('confirmar')) {
            $this->warn("Há {$total} tarefa(s). Nada foi apagado. Rode de novo com --confirmar.");

            return self::SUCCESS;
        }

        $apagadas = 0;
        Tarefa::withoutGlobalScopes()->orderBy('id')->chunkById(100, function ($tarefas) use (&$apagadas) {
            foreach ($tarefas as $tarefa) {
                $tarefa->delete();
                $apagadas++;
            }
        });

        LogAcao::query()->create([
            'user_nome' => 'sistema',
            'acao' => 'tarefa.apagar_todas',
            'descricao' => "Limpeza de tarefas: {$apagadas} apagada(s).",
            'payload' => ['apagadas' => $apagadas],
            'created_at' => now(),
        ]);

        $this->info("Apagadas: {$apagadas}. Clientes, serviços, usuários e recorrências foram mantidos.");

        return self::SUCCESS;
    }
}
