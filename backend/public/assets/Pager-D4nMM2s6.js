import{f as l,j as t,b as d}from"./index-4HQuaaf8.js";/**
 * @license lucide-react v1.56.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const c={name:"chevron-left",size:24,node:[["path",{d:"m15 18-6-6 6-6",key:"1wnfg3"}]]};c.node;const u=l(c);/**
 * @license lucide-react v1.56.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const h={name:"chevron-right",size:24,node:[["path",{d:"m9 18 6-6-6-6",key:"mthhwq"}]]};h.node;const x=l(h);function f(e,s,r){const o=Math.max(1,Math.ceil(e.length/r)),a=Math.min(s,o);return{pages:o,page:a,slice:e.slice((a-1)*r,a*r)}}function g({page:e,pages:s,size:r,total:o,setPage:a,setSize:b,testid:i="pager"}){if(!o)return null;const p=(e-1)*r+1;return t.jsxs("div",{className:"flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-t border-ivory-3 text-xs text-ink-3 print:hidden","data-testid":i,children:[t.jsxs("span",{"data-testid":`${i}-info`,children:[p,"–",Math.min(o,e*r),d("of"),o]}),t.jsxs("div",{className:"flex items-center gap-2",children:[t.jsx("select",{className:"rounded-lg border border-ivory-3 bg-white px-2 py-1",value:r,onChange:n=>{b(Number(n.target.value)),a(1)},"data-testid":`${i}-size`,"aria-label":d("Rows per page"),children:[...new Set([r,10,25,50,100])].sort((n,m)=>n-m).map(n=>t.jsxs("option",{value:n,children:[n," / page"]},n))}),t.jsx("button",{type:"button",className:"h-8 w-8 grid place-items-center rounded-full border border-ivory-3 bg-white disabled:opacity-40 hover:bg-ivory-2 transition-colors",disabled:e<=1,onClick:()=>a(e-1),"data-testid":`${i}-prev`,"aria-label":d("Previous page"),children:t.jsx(u,{size:15})}),t.jsxs("span",{className:"font-mono text-ink","data-testid":`${i}-page`,children:[e," / ",s]}),t.jsx("button",{type:"button",className:"h-8 w-8 grid place-items-center rounded-full border border-ivory-3 bg-white disabled:opacity-40 hover:bg-ivory-2 transition-colors",disabled:e>=s,onClick:()=>a(e+1),"data-testid":`${i}-next`,"aria-label":d("Next page"),children:t.jsx(x,{size:15})})]})]})}export{g as P,f as u};
