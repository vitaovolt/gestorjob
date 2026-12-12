<?php

namespace Tests\Feature;

use App\Models\Apontamento;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Notificacao;
use App\Models\Servico;
use App\Models\Tarefa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CorrecaoDezembroTest extends TestCase
{
    use RefreshDatabase;

    public function test_lista_ordena_por_data_cliente_e_servico(): void
    {
        ['admin' => $admin, 'alfa' => $alfa, 'zeta' => $zeta] = $this->cenario();
        Sanctum::actingAs($admin);

        $porData = collect($this->getJson('/api/v1/tarefas?ordenar=data')->assertOk()->json('data'))->pluck('titulo');
        $this->assertSame(['Primeira', 'Segunda'], $porData->all());

        $porCliente = collect($this->getJson('/api/v1/tarefas?ordenar=cliente')->assertOk()->json('data'))->pluck('titulo');
        $this->assertSame(['Segunda', 'Primeira'], $porCliente->all());
        $this->assertSame($alfa->id, $this->getJson('/api/v1/tarefas?ordenar=cliente')->json('data.0.cliente_id'));
        $this->assertSame($zeta->id, $this->getJson('/api/v1/tarefas?ordenar=cliente')->json('data.1.cliente_id'));

        $porServico = collect($this->getJson('/api/v1/tarefas?ordenar=servico')->assertOk()->json('data'))->pluck('titulo');
        $this->assertSame(['Primeira', 'Segunda'], $porServico->all());
    }

    public function test_entregar_marca_so_a_parte_avisa_o_outro_e_nao_muda_status(): void
    {
        ['admin' => $admin, 'colab' => $colab, 'tarefa' => $tarefa] = $this->cenario();
        $tarefa->responsaveis()->sync([$admin->id, $colab->id]);
        Sanctum::actingAs($admin);

        $this->postJson("/api/v1/tarefas/{$tarefa->id}/timer", ['fase' => 'producao'])->assertOk();
        $statusAntes = $tarefa->fresh()->status;
        Notificacao::query()->delete();

        $resposta = $this->postJson("/api/v1/tarefas/{$tarefa->id}/entregar")->assertOk();
        $resposta->assertJsonPath('data.status', $statusAntes);
        $this->assertNull($resposta->json('data.timer_aberto'));

        $entregues = collect($resposta->json('data.responsaveis'))
            ->filter(fn ($pessoa) => ! empty($pessoa['pivot']['entregue_em']))
            ->pluck('id');
        $this->assertTrue($entregues->contains($admin->id));
        $this->assertFalse($entregues->contains($colab->id));

        $this->assertDatabaseHas('tarefa_responsaveis', [
            'tarefa_id' => $tarefa->id,
            'user_id' => $admin->id,
        ]);
        $this->assertNotNull(
            $tarefa->responsaveis()->where('users.id', $admin->id)->first()->pivot->entregue_em
        );
        $this->assertDatabaseHas('notificacoes', [
            'user_id' => $colab->id,
            'tipo' => Notificacao::TIPO_PARTE_ENTREGUE,
        ]);
        $this->assertDatabaseMissing('notificacoes', [
            'user_id' => $admin->id,
            'tipo' => Notificacao::TIPO_PARTE_ENTREGUE,
        ]);
        $this->assertSame($statusAntes, $tarefa->fresh()->status);

        Notificacao::query()->delete();
        $this->postJson("/api/v1/tarefas/{$tarefa->id}/entregar")->assertOk();
        $this->assertDatabaseCount('notificacoes', 0);
    }

    public function test_quem_nao_e_responsavel_nao_entrega_a_parte(): void
    {
        ['admin' => $admin, 'tarefa' => $tarefa] = $this->cenario();
        Sanctum::actingAs($admin);

        $this->postJson("/api/v1/tarefas/{$tarefa->id}/entregar")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['entregar']);

        $this->assertDatabaseMissing('notificacoes', [
            'tipo' => Notificacao::TIPO_PARTE_ENTREGUE,
        ]);
    }

    public function test_excluir_sem_justificativa_nao_apaga_e_com_texto_grava_quem_excluiu(): void
    {
        ['admin' => $admin, 'tarefa' => $tarefa] = $this->cenario();
        Sanctum::actingAs($admin);

        $this->deleteJson("/api/v1/tarefas/{$tarefa->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['justificativa']);
        $this->assertDatabaseHas('tarefas', ['id' => $tarefa->id]);

        $this->deleteJson("/api/v1/tarefas/{$tarefa->id}", [
            'justificativa' => 'Pedido do cliente, job duplicado.',
        ])->assertOk();

        $this->assertDatabaseMissing('tarefas', ['id' => $tarefa->id]);
        $this->assertDatabaseHas('logs_acoes', [
            'acao' => 'tarefa.excluir',
            'user_id' => $admin->id,
            'user_nome' => $admin->name,
            'recurso_id' => $tarefa->id,
        ]);
    }

    public function test_timer_apenas_aberto_nao_bloqueia_exclusao(): void
    {
        ['admin' => $admin, 'empresa' => $empresa, 'tarefa' => $tarefa] = $this->cenario();
        Apontamento::query()->create([
            'empresa_id' => $empresa->id,
            'tarefa_id' => $tarefa->id,
            'user_id' => $admin->id,
            'fase' => 'producao',
            'iniciado_em' => now(),
            'encerrado_em' => null,
            'segundos' => 0,
            'custo_hora_snapshot' => 90,
        ]);
        Sanctum::actingAs($admin);

        $this->deleteJson("/api/v1/tarefas/{$tarefa->id}", [
            'justificativa' => 'Abri sem querer.',
        ])->assertOk();

        $this->assertDatabaseMissing('tarefas', ['id' => $tarefa->id]);
    }

    public function test_comando_sem_confirmar_nao_apaga_e_com_flag_apaga_tarefa_e_conserva_cliente(): void
    {
        ['cliente' => $cliente, 'tarefa' => $tarefa] = $this->cenario();

        $this->artisan('gestor:apagar-tarefas')->assertSuccessful();
        $this->assertDatabaseHas('tarefas', ['id' => $tarefa->id]);
        $this->assertDatabaseHas('clientes', ['id' => $cliente->id]);

        $this->artisan('gestor:apagar-tarefas', ['--confirmar' => true])->assertSuccessful();
        $this->assertDatabaseMissing('tarefas', ['id' => $tarefa->id]);
        $this->assertDatabaseHas('clientes', ['id' => $cliente->id]);
        $this->assertDatabaseHas('logs_acoes', ['acao' => 'tarefa.apagar_todas']);
    }

    public function test_prefixo_curto_falha_e_com_confirmar_apaga_so_o_teste_com_hora(): void
    {
        ['empresa' => $empresa, 'admin' => $admin, 'cliente' => $cliente, 'tarefa' => $tarefa] = $this->cenario();
        $testeCliente = Cliente::factory()->create([
            'empresa_id' => $empresa->id,
            'nome_fantasia' => 'ZZ Teste 12dez',
        ]);
        $testeServico = Servico::factory()->create([
            'empresa_id' => $empresa->id,
            'nome' => 'ZZ Servico 12dez',
        ]);
        $teste = Tarefa::factory()->create([
            'empresa_id' => $empresa->id,
            'cliente_id' => $testeCliente->id,
            'servico_id' => $testeServico->id,
            'titulo' => 'ZZ Tarefa entrega',
            'status' => 'execucao',
        ]);
        Apontamento::query()->create([
            'empresa_id' => $empresa->id,
            'tarefa_id' => $teste->id,
            'user_id' => $admin->id,
            'fase' => 'producao',
            'iniciado_em' => now()->subMinute(),
            'encerrado_em' => now(),
            'segundos' => 40,
            'custo_hora_snapshot' => 90,
        ]);

        $this->artisan('gestor:apagar-prefixo', ['prefixo' => 'ZZ'])->assertFailed();
        $this->artisan('gestor:apagar-prefixo', ['prefixo' => 'ZZ '])->assertSuccessful();
        $this->assertDatabaseHas('tarefas', ['id' => $teste->id]);

        $this->artisan('gestor:apagar-prefixo', ['prefixo' => 'ZZ ', '--confirmar' => true])->assertSuccessful();

        $this->assertDatabaseMissing('tarefas', ['id' => $teste->id]);
        $this->assertDatabaseMissing('apontamentos', ['tarefa_id' => $teste->id]);
        $this->assertDatabaseMissing('clientes', ['id' => $testeCliente->id]);
        $this->assertDatabaseMissing('servicos', ['id' => $testeServico->id]);
        $this->assertDatabaseHas('tarefas', ['id' => $tarefa->id]);
        $this->assertDatabaseHas('clientes', ['id' => $cliente->id]);
        $this->assertDatabaseHas('logs_acoes', ['acao' => 'teste.apagar_prefixo']);
    }

    /**
     * @return array{admin: User, colab: User, empresa: Empresa, cliente: Cliente, alfa: Cliente, zeta: Cliente, tarefa: Tarefa}
     */
    private function cenario(): array
    {
        $empresa = Empresa::factory()->create();
        $admin = User::factory()->create([
            'empresa_id' => $empresa->id,
            'papel' => 'admin',
            'name' => 'Marina Admin',
        ]);
        $colab = User::factory()->create([
            'empresa_id' => $empresa->id,
            'papel' => 'colaborador',
            'name' => 'Caio Colab',
        ]);
        $alfa = Cliente::factory()->create([
            'empresa_id' => $empresa->id,
            'nome_fantasia' => 'Alfa',
        ]);
        $zeta = Cliente::factory()->create([
            'empresa_id' => $empresa->id,
            'nome_fantasia' => 'Zeta',
        ]);
        $social = Servico::factory()->create([
            'empresa_id' => $empresa->id,
            'nome' => 'Social',
        ]);
        Tarefa::factory()->create([
            'empresa_id' => $empresa->id,
            'cliente_id' => $zeta->id,
            'servico_id' => $social->id,
            'titulo' => 'Primeira',
            'prazo_em' => '2026-01-02 18:00:00',
            'status' => 'a_fazer',
        ]);
        $tarefa = Tarefa::factory()->create([
            'empresa_id' => $empresa->id,
            'cliente_id' => $alfa->id,
            'servico_id' => null,
            'titulo' => 'Segunda',
            'prazo_em' => '2026-01-10 18:00:00',
            'status' => 'a_fazer',
        ]);

        return [
            'admin' => $admin,
            'colab' => $colab,
            'empresa' => $empresa,
            'cliente' => $alfa,
            'alfa' => $alfa,
            'zeta' => $zeta,
            'tarefa' => $tarefa,
        ];
    }
}
