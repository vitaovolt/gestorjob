<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->gravar(true);
    }

    public function down(): void
    {
        $this->gravar(false);
    }

    private function gravar(bool $ligado): void
    {
        foreach (DB::table('empresas')->select('id', 'configuracao')->orderBy('id')->get() as $empresa) {
            $config = json_decode($empresa->configuracao ?? '[]', true);
            if (! is_array($config)) {
                $config = [];
            }
            $config['timer_ao_abrir'] = $ligado;
            DB::table('empresas')->where('id', $empresa->id)->update([
                'configuracao' => json_encode($config),
            ]);
        }
    }
};
