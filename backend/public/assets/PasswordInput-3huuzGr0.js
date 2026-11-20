import{f as d,j as t,r as o,b as r}from"./index-4HQuaaf8.js";/**
 * @license lucide-react v1.56.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const c={name:"eye-off",size:24,node:[["path",{d:"M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49",key:"ct8e1f"}],["path",{d:"M14.084 14.158a3 3 0 0 1-4.242-4.242",key:"151rxh"}],["path",{d:"M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143",key:"13bj9a"}],["path",{d:"m2 2 20 20",key:"1ooewy"}]]};c.node;const h=d(c);/**
 * @license lucide-react v1.56.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const l={name:"eye",size:24,node:[["path",{d:"M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0",key:"1nclc0"}],["circle",{cx:"12",cy:"12",r:"3",key:"1v7zrd"}]]};l.node;const j=d(l),m=o.forwardRef(function({className:p="input",...i},u){const[e,x]=o.useState(!1),n=p.split(/\s+/),y=n.filter(s=>/^m[trblxy]?-/.test(s)),f=n.filter(s=>!/^m[trblxy]?-/.test(s));return t.jsxs("div",{className:`relative ${y.join(" ")}`,children:[t.jsx("input",{...i,ref:u,type:e?"text":"password",className:`${f.join(" ")} !pr-12`}),t.jsx("button",{type:"button",className:"absolute right-2 top-1/2 -translate-y-1/2 rounded-lg p-2 text-ink-3 hover:text-ink","aria-label":r(e?"Hide password":"Show password"),title:r(e?"Hide password":"Show password"),"aria-pressed":e,onClick:()=>x(s=>!s),"data-testid":i["data-testid"]?`${i["data-testid"]}-visibility`:void 0,children:e?t.jsx(h,{size:18,"aria-hidden":"true"}):t.jsx(j,{size:18,"aria-hidden":"true"})})]})});function b(a){return a.type==="password"?t.jsx(m,{...a}):t.jsx("input",{...a})}export{j as E,m as P,b as T};
