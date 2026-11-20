import { LiveInput, LiveSelect, LiveTextarea, LiveForm } from '../components/LiveFields';
import { t } from "../lib/i18n";
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Plus, Save, Trash2 } from 'lucide-react';
import { api } from '../lib/api';
import DataTable from '../components/DataTable';
const EMPTY = {
  title: '',
  category: 'faq',
  body: '',
  is_public: true
};
export default function Knowledge() {
  const [rows, setRows] = useState([]);
  const [form, setForm] = useState(EMPTY);
  const [editId, setEditId] = useState(null);
  const load = () => api('/knowledge?details=1').then(setRows).catch(e => toast.error(e.message));
  useEffect(() => {
    load();
  }, []);
  const save = async e => {
    e.preventDefault();
    try {
      await api(editId ? `/knowledge/${editId}` : '/knowledge', {
        method: editId ? 'PUT' : 'POST',
        body: {
          data: {
            type: 'knowledgeArticle',
            attributes: {
              ...form,
              is_public: !!form.is_public
            }
          }
        }
      });
      toast.success('Saved. The chatbot uses it from the next message.');
      setForm(EMPTY);
      setEditId(null);
      load();
    } catch (err) {
      toast.error(err.message);
    }
  };
  const edit = r => {
    setEditId(r.id);
    setForm({
      title: r.title,
      category: r.category,
      body: r.body,
      is_public: !!r.is_public
    });
  };
  const remove = async id => {
    await api(`/knowledge/${id}`, {
      method: 'DELETE'
    });
    load();
  };
  return <div className="max-w-6xl">
      <p className="label">{t("What the chatbot knows")}</p>
      <h1 className="font-display text-4xl sm:text-5xl mt-2" data-testid="knowledge-page-title">{t("Knowledge Articles")}</h1>
      <div className="grid lg:grid-cols-[1fr_380px] gap-6 mt-8">
        <DataTable testid="knowledge" title={t("Knowledge articles")} rows={rows} empty={t("No articles yet.")} columns={[{
        key: 'title',
        label: t("Title"),
        text: r => r.title,
        render: r => <span className="font-medium">{r.title}</span>
      }, {
        key: 'category',
        label: t("Category"),
        text: r => r.category
      }, {
        key: 'public',
        label: t("Public"),
        text: r => r.is_public ? 'Yes' : 'Staff/members only'
      }, {
        key: 'body',
        label: t("Content"),
        text: r => r.body,
        render: r => <span className="text-ink-3 line-clamp-2 max-w-xs block">{r.body}</span>
      }, {
        key: 'act',
        print: false,
        className: 'text-right whitespace-nowrap',
        render: r => <span className="inline-flex gap-2">
            <button className="btn-ghost !px-3 !py-1.5" onClick={() => edit(r)} data-testid="knowledge-edit-button">{t("Edit")}</button>
            <button className="btn-ghost !px-3 !py-1.5 hover:!text-rust" onClick={() => remove(r.id)} data-testid="knowledge-delete-button" aria-label={t("Delete")}><Trash2 size={14} /></button></span>
      }]} details={r => ({
        title: r.title,
        subtitle: r.category,
        fields: [['Category', r.category], ['Public chatbot', r.is_public ? 'Yes' : 'No']],
        extra: <><p className="label mb-2">{t("Content")}</p><p className="text-sm whitespace-pre-line" data-testid="knowledge-details-body">{r.body}</p><button className="btn-ghost mt-4" onClick={() => edit(r)} data-testid="knowledge-details-edit">{t("Edit")}</button></>
      })} />
        <LiveForm onSubmit={save} className="card p-5 h-fit lg:sticky lg:top-10 space-y-4" data-testid="knowledge-form">
          <p className="font-display text-xl">{editId ? t("Edit article") : t("New article")}</p>
          <LiveInput required maxLength={200} validationLabel="Title" className="input" placeholder={t("Title")} value={form.title} onChange={e => setForm({
          ...form,
          title: e.target.value
        })} data-testid="knowledge-title-input" aria-label={t("Title")} />
          <LiveSelect className="input" value={form.category} onChange={e => setForm({
          ...form,
          category: e.target.value
        })} data-testid="knowledge-category-select" aria-label="knowledge category select">
            {['plan', 'policy', 'faq', 'service'].map(c => <option key={c}>{c}</option>)}
          </LiveSelect>
          <LiveTextarea required validationLabel="Article content" className="input" rows={8} placeholder={t("Plain text the chatbot should know")} value={form.body} onChange={e => setForm({
          ...form,
          body: e.target.value
        })} data-testid="knowledge-body-input" aria-label={t("Plain text the chatbot should know")} />
          <label className="flex items-center gap-2 text-sm"><LiveInput type="checkbox" checked={form.is_public} onChange={e => setForm({
            ...form,
            is_public: e.target.checked
          })} data-testid="knowledge-public-checkbox" />{t("Visible to the public chatbot")}</label>
          <div className="flex gap-2">
            <button className="btn-ink flex-1" data-testid="knowledge-save-button">{editId ? <Save size={15} /> : <Plus size={15} />} {editId ? t("Save changes") : t("Add article")}</button>
            {editId && <button type="button" className="btn-ghost" onClick={() => {
            setEditId(null);
            setForm(EMPTY);
          }}>{t("Cancel")}</button>}
          </div>
        </LiveForm>
      </div>
    </div>;
}
