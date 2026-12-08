import React, { useEffect, useState } from 'react';
import { Navigate } from 'react-router-dom';
import { useAuth } from '../auth/AuthContext';
import api from '../../services/api';
import { ErrorState, LoadingSkeleton, Toast } from '../../components/feedback/Feedback';

const roles = { receptionist: 'Recepção', veterinarian: 'Veterinário', admin: 'Administrador' };
const initial = { name: '', email: '', password: '', role: 'receptionist' };

export default function TeamPage() {
  const { user } = useAuth();
  const [users, setUsers] = useState([]);
  const [form, setForm] = useState(initial);
  const [revision, setRevision] = useState(0);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState(false);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    if (user?.role !== 'admin') return;
    let active = true;
    setLoading(true);
    setLoadError(false);
    api.get('/users').then(({ data }) => { if (active) setUsers(data); })
      .catch(() => { if (active) setLoadError(true); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [revision, user?.role]);

  async function save(id, changes) {
    setSaving(true);
    setError('');
    try {
      const response = id ? await api.patch(`/users/${id}`, changes) : await api.post('/users', changes);
      setUsers(current => id ? current.map(item => item.id === id ? response.data : item) : [...current, response.data]);
      if (!id) setForm(initial);
    } catch (failure) {
      setError(Object.values(failure.response?.data?.errors || {}).flat().join(' ') || 'Não foi possível salvar a alteração.');
    } finally {
      setSaving(false);
    }
  }
  if (user?.role !== 'admin') return <Navigate to="/" replace />;
  return (
    <section className="clients-page">
      <h1>Equipe</h1>
      <form className="client-form-panel" onSubmit={e => { e.preventDefault(); save(null, form); }}>
        <h2>Cadastrar usuário</h2>
        <div className="client-form-grid">
          {Object.entries({ name: 'Nome', email: 'E-mail', password: 'Senha inicial' }).map(([key, label]) =>
            <label key={key} className="client-field">{label}<input required type={key === 'name' ? 'text' : key}
              autoComplete={key === 'password' ? 'new-password' : 'off'} minLength={key === 'password' ? 8 : undefined}
              value={form[key]} onChange={e => setForm({ ...form, [key]: e.target.value })} /></label>)}
          <label className="client-field">Perfil<select value={form.role} onChange={e => setForm({ ...form, role: e.target.value })}>
            {Object.entries(roles).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
          </select></label>
        </div>
        <button className="btn btn-primary" disabled={saving}>Cadastrar</button>
      </form>
      {error && <Toast tone="error" message={error} />}
      {loading ? <LoadingSkeleton label="Carregando equipe..." /> : loadError
        ? <ErrorState message="Não foi possível carregar a equipe." onRetry={() => setRevision(n => n + 1)} />
        : <div className="clients-table-wrapper"><table className="clients-table">
          <thead><tr><th>Nome</th><th>E-mail</th><th>Perfil</th><th>Acesso</th></tr></thead>
          <tbody>{users.map(item => <tr key={item.id}>
            <td>{item.name}</td><td>{item.email}</td>
            <td><select aria-label={`Perfil de ${item.name}`} value={item.role} disabled={saving || item.id === user.id}
              onChange={e => save(item.id, { role: e.target.value })}>
              {Object.entries(roles).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
            </select></td>
            <td><button className="btn btn-secondary" disabled={saving || item.id === user.id}
              onClick={() => save(item.id, { active: !item.active })}>{item.active ? 'Desativar' : 'Ativar'}</button></td>
          </tr>)}</tbody>
        </table></div>}
    </section>
  );
}
