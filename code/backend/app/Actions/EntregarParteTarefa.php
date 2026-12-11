<?php

namespace App\Actions;

use App\Models\Apontamento;
use App\Models\Notificacao;
use App\Models\Tarefa;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EntregarParteTarefa
{
    public function __construct(
        private PausarTimer $pausarTimer,
        private NotificarResponsaveisTarefa $notificar,
    ) {}

    public function handle(Tarefa $tarefa, User $user): void
    {
        $responsavel = $tarefa->responsaveis()->where('users.id', $user->id)->first();
        if (! $responsavel) {
            throw ValidationException::withMessages([
                'entregar' => 'Só quem é responsável entrega a própria parte.',
            ]);
        }

        if ($responsavel->pivot->entregue_em) {
            return;
        }

        $timerAberto = Apontamento::query()
            ->where('tarefa_id', $tarefa->id)
            ->where('user_id', $user->id)
            ->whereNull('encerrado_em')
            ->exists();

        DB::transaction(function () use ($tarefa, $user, $timerAberto) {
            $tarefa->responsaveis()->updateExistingPivot($user->id, [
                'entregue_em' => now(),
            ]);
            if ($timerAberto) {
                $this->pausarTimer->handle($tarefa, $user);
            }
        });

        $this->notificar->handle(
            $tarefa->fresh(['responsaveis']),
            Notificacao::TIPO_PARTE_ENTREGUE,
            $user->name.' entregou a parte',
            $tarefa->titulo,
            null,
            $user->id,
        );
    }
}
