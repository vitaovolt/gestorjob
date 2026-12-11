import { useEffect, useState } from 'react'
import { getTarefa, listTarefas } from '../api/dominio'
import AppShell from '../components/layout/AppShell.jsx'
import TaskDrawer from '../components/kanban/TaskDrawer.jsx'
import { useAuth } from '../context/AuthContext'
import { useToast } from '../context/ToastContext'
import { formatarData, temPermissao } from '../utils/format'
import { COLUNAS } from './kanbanLabels'

function rotuloGrupo(tarefa, ordenar) {
  if (ordenar === 'cliente') return tarefa.cliente?.nome_fantasia || 'Sem cliente'
  if (ordenar === 'servico') return tarefa.servico?.nome || 'Sem serviço'
  if (!tarefa.prazo_em) return 'Sem prazo'
  return formatarData(tarefa.prazo_em)
}

function agrupar(lista, ordenar) {
  const grupos = []
  const indice = new Map()
  for (const tarefa of lista) {
    const titulo = rotuloGrupo(tarefa, ordenar)
    if (!indice.has(titulo)) {
      const grupo = { titulo, itens: [] }
      indice.set(titulo, grupo)
      grupos.push(grupo)
    }
    indice.get(titulo).itens.push(tarefa)
  }
  return grupos
}

export default function ListaPage() {
  const { user } = useAuth()
  const { showToast } = useToast()
  const [tarefas, setTarefas] = useState([])
  const [aberta, setAberta] = useState(null)
  const [visao, setVisao] = useState('todas')
  const [ordenar, setOrdenar] = useState('data')
  const [busca, setBusca] = useState('')
  const [erro, setErro] = useState('')
  const verAgendadas = user?.papel === 'admin' || user?.papel === 'gerente'

  async function recarregar(filtro = visao, ordem = ordenar) {
    const params = { ordenar: ordem }
    if (filtro !== 'todas') params.visao = filtro
    const t = await listTarefas(params)
    setTarefas(t.data || [])
  }

  useEffect(() => {
    recarregar().catch(() => {
      setErro('Não foi possível carregar a lista. Confira se a API está no ar.')
      showToast('Não foi possível carregar as tarefas. Suba a API em :8000.', 'erro')
    })
  }, [visao, ordenar])

  async function abrir(tarefa) {
    try {
      const payload = await getTarefa(tarefa.id)
      setAberta(payload.data)
    } catch {
      showToast('Não foi possível abrir a tarefa.', 'erro')
    }
  }

  function onAtualizada(tarefa) {
    setAberta(tarefa)
    setTarefas((lista) => lista.map((item) => (item.id === tarefa.id ? { ...item, ...tarefa } : item)))
  }

  function onExcluida(id) {
    setAberta(null)
    setTarefas((lista) => lista.filter((item) => item.id !== id))
  }

  const termo = busca.trim().toLowerCase()
  const filtradas = termo
    ? tarefas.filter((t) => {
        const hay = `${t.titulo} ${t.cliente?.nome_fantasia || ''} ${t.servico?.nome || ''}`.toLowerCase()
        return hay.includes(termo)
      })
    : tarefas
  const grupos = agrupar(filtradas, ordenar)

  return (
    <AppShell
      title="Lista de tarefas"
      cta={temPermissao(user, 'criar_tarefas') ? { label: '+ Tarefa', to: '/tarefas/nova' } : undefined}
    >
      {erro ? <p className="mb-3 font-semibold text-[#b42318]">{erro}</p> : null}
      <div className="mb-3 flex flex-wrap items-center gap-3">
        <input
          type="search"
          value={busca}
          onChange={(e) => setBusca(e.target.value)}
          placeholder="Buscar por tarefa ou cliente"
          className="w-full max-w-sm rounded-lg border border-[var(--line)] px-3 py-2 text-sm"
        />
        <label className="flex items-center gap-2 text-xs font-extrabold text-[var(--moss)]">
          Ordenar
          <select
            value={ordenar}
            data-testid="lista-ordenar"
            onChange={(e) => setOrdenar(e.target.value)}
            className="rounded-lg border border-[var(--line)] bg-white px-2 py-1 text-sm font-bold text-[var(--ink)]"
          >
            <option value="data">Data</option>
            <option value="cliente">Cliente</option>
            <option value="servico">Serviço</option>
          </select>
        </label>
        {[
          ['todas', 'Todas'],
          ['atrasadas', 'Atrasadas'],
          ...(verAgendadas ? [['agendadas', 'Agendadas']] : []),
        ].map(([id, label]) => (
          <button
            key={id}
            type="button"
            data-testid={`lista-visao-${id}`}
            onClick={() => setVisao(id)}
            className={`rounded-full border px-3 py-1 text-xs font-extrabold ${
              visao === id
                ? 'border-[var(--orange)] bg-[var(--orange-soft)] text-[var(--orange)]'
                : 'border-[var(--line)] text-[var(--moss)]'
            }`}
          >
            {label}
          </button>
        ))}
        <span className="text-xs font-bold text-[var(--muted)]">{filtradas.length} tarefa(s)</span>
      </div>

      <div className="space-y-4" data-testid="lista-tarefas">
        {grupos.length === 0 ? (
          <p className="rounded-[12px] border border-[var(--line)] bg-white px-4 py-10 text-center text-[var(--muted)]">
            Nenhuma tarefa nesta visão.
          </p>
        ) : (
          grupos.map((grupo) => (
            <section key={grupo.titulo}>
              <h2 className="mb-2 text-sm font-extrabold text-[var(--moss)]">{grupo.titulo}</h2>
              <div className="overflow-hidden rounded-[12px] border border-[var(--line)] bg-white">
                {grupo.itens.map((tarefa) => (
                  <button
                    key={tarefa.id}
                    type="button"
                    data-testid={`lista-tarefa-${tarefa.id}`}
                    data-atrasada={tarefa.atrasada ? 'sim' : 'nao'}
                    onClick={() => abrir(tarefa)}
                    className={`flex w-full cursor-pointer items-center gap-3 border-b border-[var(--line)] px-4 py-3 text-left last:border-0 hover:brightness-[0.98] ${
                      tarefa.atrasada ? 'bg-[#b42318]/15' : 'bg-white'
                    }`}
                  >
                    <span className="min-w-0 flex-1">
                      <strong className="block text-[var(--ink)]">{tarefa.titulo}</strong>
                      <span className="text-xs text-[var(--muted)]">
                        {tarefa.cliente?.nome_fantasia || 'Sem cliente'}
                        {tarefa.servico?.nome ? ` · ${tarefa.servico.nome}` : ''}
                      </span>
                    </span>
                    <span className="shrink-0 text-xs font-bold text-[var(--moss)]">
                      {COLUNAS.find((c) => c.id === tarefa.status)?.label || tarefa.status}
                    </span>
                    <span className="shrink-0 text-xs font-bold text-[var(--muted)]">
                      {formatarData(tarefa.prazo_em)}
                    </span>
                  </button>
                ))}
              </div>
            </section>
          ))
        )}
      </div>

      {aberta ? (
        <TaskDrawer tarefa={aberta} onClose={() => setAberta(null)} onAtualizada={onAtualizada} onExcluida={onExcluida} />
      ) : null}
    </AppShell>
  )
}
