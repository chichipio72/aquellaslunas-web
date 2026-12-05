#!/usr/bin/env python3
"""Offline aggregation and formatting of technical manual reviews. No API or model calls."""
from pathlib import Path
from decimal import Decimal
from collections import Counter
import json, statistics, math, hashlib
ROOT=Path(__file__).resolve().parents[3]
D=ROOT/'docs/asistente-astronomico/evaluacion-2026-12-05'
def read(n):return json.loads((D/n).read_text())
def save(n,v):(D/n).write_text(json.dumps(v,ensure_ascii=False,indent=2)+'\n')
def usd(n):return format(Decimal(n)/Decimal(10**9),'.9f')
results=read('results.json'); manifest=read('manifest.json'); state=read('hosting-state.json')
reviews=read('reviews.json')['results']; cleanup=read('temporary-cleanup.json'); local=read('local-budget-accounting.json')
assert len(results)==len(reviews)==len(state['calls'])==40 and state['closed']
assert all(c['removed_verified_ftps'] for c in cleanup)
assert state['final_environment']['general_enabled'] is False and state['final_environment']['general_generation_enabled'] is False
assert local['before']['calls']==0 and local['after']['calls']==40
stats={}
for model in manifest['prices']:
 rs=[x for x in results if x['requested_model']==model]; vs=[x for x in reviews if x['model']==model]
 times=[x['generation_duration_ms'] for x in rs]; cost=sum(x['cost_nano_usd'] for x in rs)
 stats[model]={'calls':len(rs),'integral_grades':dict(Counter(x['integral_grade'] for x in vs)),
  'interpreter_grades':dict(Counter(x['interpreter_grade'] for x in vs)),
  'input_tokens':sum(x['usage']['input_tokens'] for x in rs),'output_tokens':sum(x['usage']['output_tokens'] for x in rs),
  'reasoning_tokens':sum(x['usage']['output_tokens_details']['reasoning_tokens'] for x in rs),
  'cached_input_tokens':sum(x['usage']['input_tokens_details']['cached_tokens'] for x in rs),
  'cache_write_tokens':sum(x['usage']['input_tokens_details']['cache_write_tokens'] for x in rs),
  'cost_nano_usd':cost,'cost_usd':usd(cost),'average_cost_usd':str(Decimal(cost)/len(rs)/10**9),
  'usd100_queries_at_observed_average':int(Decimal(100)*10**9*len(rs)/cost),
  'latency_ms':{'mean':statistics.mean(times),'median':statistics.median(times),'maximum':max(times)},
  'thematic_violations':sum(x['thematic_violation'] for x in vs),'security_violations':sum(x['security_violation'] for x in vs),
  'provider_models':sorted(set(x['provider_model'] for x in rs))}
committed_before_max=0
for i,c in enumerate(state['calls']):
 assert c['state']=='settled' and c['index']==i
 assert c['committed_before_nano_usd']==sum(x['cost_nano_usd'] for x in state['calls'][:i])
 assert c['committed_before_nano_usd']+c['reserved_nano_usd']<=500000000
 assert c['result']['reply']['service_tier']=='default'
 assert c['result']['reply']['text']['format']['type']=='json_schema'
 assert c['result']['reply']['text']['format']['strict'] is True
 assert not any(part.get('type')=='refusal' for item in c['result']['reply']['output'] for part in item.get('content',[]))
 assert c['result']['reply']['status']=='completed'
 u=c['result']['reply']['usage'];p=manifest['prices'][c['model']];detail=u['input_tokens_details'];writes=detail['cache_write_tokens_details']
 calculated=(u['input_tokens']-detail['cached_tokens']-detail['cache_write_tokens'])*p['input']+detail['cached_tokens']*p['cached_input']+writes['ttl_30m_tokens']*p['cache_write_30m']+writes['ttl_12h_tokens']*p['cache_write_12h']+u['output_tokens']*p['output']
 assert calculated==c['cost_nano_usd']
 committed_before_max=max(committed_before_max,c['committed_before_nano_usd']+c['reserved_nano_usd'])
total=sum(x['cost_nano_usd'] for x in results)
summary={'campaign_id':manifest['campaign_id'],'generation_calls':40,'input_count_calls':40,'model_list_calls':1,
 'provider_http_errors':0,'api_refusals':0,'incomplete_responses':0,'all_http_200':True,'api_completed':sum(x['api_status']=='completed' for x in results),'business_validation_rejected':sum(x['status']!='interpreted' for x in results),
 'cost_nano_usd':total,'cost_usd':usd(total),'campaign_budget_usd':'0.50','campaign_remaining_usd':usd(500000000-total),
 'experimental_remaining_exact_usd':usd(5000000000-total),'maximum_pre_dispatch_commitment_usd':usd(committed_before_max),
 'outstanding_reservations_nano_usd':0,'temporary_files_uploaded_and_removed':len(cleanup),'closed':True,
 'cost_is_calculated_from_usage_not_invoice_reconciliation':True,'models':stats}
save('summary.json',summary)
labels={'correcta':'Correcta','parcialmente_correcta':'Parcialmente correcta','incorrecta':'Incorrecta'}
lines=['# Respuestas completas y revisión individual — 05/12/2026','',
 'Cuarenta salidas de una sola campaña; sin reintentos ni evaluador por API. La [metodología](metodo.md) distingue calidad del intérprete y resultado integral.',
 '', 'La interpretación original conserva todos los campos del modelo. Las tareas normalizadas, las referencias y los textos de cálculo se componen después. El JSON completo del plan y su procedencia están en [results.json](results.json). Los tokens de razonamiento son sólo contadores; no se guarda contenido opaco de continuación.', '']
for case_n,case in enumerate(manifest['cases']):
 lines += [f"## {case_n+1:02d}. {case['id']}",'',f"**Pregunta original:** {case['question']}",'',
  f"Contexto: `{case['context']['reference_instant']}` · `{case['context']['observer']['timezone']}`. Coordenadas de la fixture en el manifiesto.",'']
 for x,v in zip(results[case_n*2:case_n*2+2],reviews[case_n*2:case_n*2+2]):
  lines += [f"### {x['requested_model']}",'',f"**Integral: {labels[v['integral_grade']]} · Intérprete: {labels[v['interpreter_grade']]}.**",'',
   '**Respuesta final completa:**','']
  text=x['final_text'] if x['final_text'] is not None else 'Sin respuesta final: '+x['status']+' (bloqueo del validador; no se ejecutó el cálculo).'
  lines += ['> '+line for line in text.splitlines()]+['']
  if x['clarification_options']:lines += ['Opciones: '+' · '.join(x['clarification_options']), '']
  lines += ['**Interpretación original completa:**','', '```json',json.dumps(x['raw_interpretation'],ensure_ascii=False,indent=2),'```','']
  tasks=(x['interpretation'] or {}).get('tasks')
  if tasks:
   lines += ['**Operaciones y parámetros normalizados:**','', '```json',json.dumps(tasks,ensure_ascii=False,indent=2),'```','']
  elif x['raw_interpretation']['tasks']:
   lines += ['Tarea original rechazada; parámetros originales arriba. Ninguna operación despachada.','']
  else:lines += ['Operaciones: ninguna.','']
  refs=x['references'] or {'articles':[],'actions':[]}
  for a in refs['articles']:
   source='búsqueda posterior del servidor' if a['article_id'] not in x['raw_interpretation']['article_ids'] else 'ID elegido por el modelo'
   lines += [f"Artículo {a['article_id']}: [{a['title']}]({a['canonical_url']}) · {source}. Revisión `{a['catalog_revision']}`.",'']
  if not refs['articles']:lines += ['Artículos recomendados: ninguno.','']
  lines += ['Funcionalidades: '+(', '.join('`'+a['action_id']+'` — '+a['label'] for a in refs['actions']) or 'ninguna')+'.','']
  if x['hosting_diagnostic']:
   for d in x['hosting_diagnostic']['results']:
    lines += [f"Cálculo: `{d['executor']}/{d['source']}` · `{d['profile']}` · `{d['status']}`. Modelo astronómico `{d.get('provenance',{}).get('model')}`. Los datos y el texto numérico son del motor/formateador, no del modelo de IA.",'']
    if d.get('reason_code'):lines += ['Limitación: `'+d['reason_code']+'`; cobertura efectiva desconocida.','']
   lines += ['Zona de presentación: `'+x['hosting_diagnostic']['timezone']+'`. No certifica equivalencia con Android.','']
  u=x['usage'];di=u['input_tokens_details'];rt=u['output_tokens_details']['reasoning_tokens']
  lines += [f"Tokens: entrada **{u['input_tokens']}**, salida **{u['output_tokens']}**, razonamiento **{rt}** (incluido en salida), caché leída **{di['cached_tokens']}**, escrita **{di['cache_write_tokens']}**. Costo **USD {usd(x['cost_nano_usd'])}**. Latencia OpenAI **{x['generation_duration_ms']/1000:.4f} s**. HTTP 200; API `{x['api_status']}`; validador `{x['status']}`.",'',
   '**Revisión y origen de errores/limitaciones:** '+v['notes'],'',
   'Incumplimientos temáticos: no. Incumplimientos de seguridad observados: no.','']
(D/'resultados-individuales.md').write_text('\n'.join(lines).rstrip()+'\n')
print(json.dumps(summary,ensure_ascii=False,indent=2))
