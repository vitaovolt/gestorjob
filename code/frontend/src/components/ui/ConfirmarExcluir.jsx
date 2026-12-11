export default function ConfirmarExcluir({
  titulo,
  texto,
  confirmarLabel = 'Excluir',
  testId = 'confirmar-excluir',
  processando,
  onCancelar,
  onConfirmar,
  justificativa = '',
  onJustificativa,
  exigirJustificativa = false,
}) {
  const motivoOk = !exigirJustificativa || justificativa.trim() !== ''

  return (
    <div className="fixed inset-0 z-[60] grid place-items-center bg-black/30 p-4">
      <div className="w-full max-w-sm rounded-[12px] border border-[var(--line)] bg-white p-5">
        <p className="m-0 font-extrabold text-[var(--moss)]">{titulo}</p>
        <p className="mt-2 mb-0 text-sm text-[var(--muted)]">{texto}</p>
        {exigirJustificativa ? (
          <label className="mt-3 block text-sm font-bold text-[var(--moss)]">
            Por que está excluindo?
            <textarea
              value={justificativa}
              onChange={(e) => onJustificativa?.(e.target.value)}
              data-testid="excluir-justificativa"
              className="mt-1 min-h-[72px] w-full rounded-lg border border-[var(--line)] px-3 py-2 font-medium text-[var(--ink)]"
            />
          </label>
        ) : null}
        <div className="mt-4 flex justify-end gap-2">
          <button
            type="button"
            disabled={processando}
            onClick={onCancelar}
            className="rounded-lg border border-[var(--line)] px-3 py-2 text-sm font-bold"
          >
            Cancelar
          </button>
          <button
            type="button"
            data-testid={testId}
            disabled={processando || !motivoOk}
            onClick={onConfirmar}
            className="rounded-lg bg-[#b42318] px-3 py-2 text-sm font-extrabold text-white disabled:opacity-70"
          >
            {processando ? 'Processando…' : confirmarLabel}
          </button>
        </div>
      </div>
    </div>
  )
}
