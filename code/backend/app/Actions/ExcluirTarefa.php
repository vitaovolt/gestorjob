<?php

namespace App\Actions;

use App\Models\Tarefa;
use App\Support\Auditoria;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ExcluirTarefa
{
    public function handle(Tarefa $tarefa, string $justificativa): void
    {
        $temHistorico = $tarefa->apontamentos()
            ->where(function ($query) {
                $query->where('segundos', '>', 0)->orWhereNotNull('encerrado_em');
            })
            ->exists();

        if ($temHistorico) {
            throw new HttpException(
                409,
                'Não dá para excluir: esta tarefa tem horas apontadas. Mantenha o histórico.',
            );
        }

        Auditoria::registrar(
            'tarefa.excluir',
            'Tarefa excluída: '.$tarefa->titulo,
            $tarefa,
            [
                'justificativa' => $justificativa,
                'titulo' => $tarefa->titulo,
                'cliente_id' => $tarefa->cliente_id,
            ],
        );

        $tarefa->delete();
    }
}
