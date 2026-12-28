/**
 * Build-time half of «what the visitor sees first». The static pages are made when the site is published; a button
 * switched off or a page photo replaced after that is written by the API into /site-state.js (App\Support\SiteState):
 *   window.__SITE_STATE = { hidden: ['page.button'], photos: { 'page-slug': { url, width, height, alt_ar, alt_en } | null },
 *                           frame: { style, cards, motion } }
 * SITE_STATE_BOOT applies it while the page is still being read, before anything is drawn. The app takes over from it:
 * composables/usePageContent.ts starts with the same photo, plugins/site-buttons.ts with the same buttons,
 * plugins/photo-frames.ts with the same photo frame, and plugins/static-refresh.ts reads the rest again.
 */
import type { DirectiveNode, ElementNode, NodeTransform, SimpleExpressionNode, TemplateChildNode } from '@vue/compiler-core'

const KEY = /^'([a-z0-9_-]+\.[a-z0-9_]+)'$/

/** The one button a condition asks about, `$btn(…)`; null when it has several, or shows without the button too (`||`). */
export function buttonOf(condition: string): string | null {
  const start = condition.indexOf('$btn(')
  if (start < 0 || condition.includes('$btn(', start + 1)) return null
  let depth = 1
  let end = start + 5
  for (; end < condition.length && depth; end++) depth += condition[end] === '(' ? 1 : condition[end] === ')' ? -1 : 0
  const rest = condition.slice(0, start) + condition.slice(end)
  return depth || /\|\||\?(?!\.)|!\s*$/.test(condition.slice(0, start)) || rest.includes('||') ? null : condition.slice(start + 5, end - 1).trim()
}

const mark = (el: ElementNode, arg: string, from: DirectiveNode) => {
  if (el.props.some((p) => (p.type === 6 ? p.name === 'data-btn' : p.type === 7 && p.arg?.type === 4 && p.arg.content === 'data-btn'))) return
  const loc = from.loc
  const key = KEY.exec(arg)?.[1]
  if (key) {
    el.props.push({ type: 6, name: 'data-btn', nameLoc: loc, value: { type: 2, content: key, loc }, loc })
    return
  }
  const expression = (content: string, isStatic: boolean): SimpleExpressionNode => ({ type: 4, content, isStatic, constType: isStatic ? 3 : 0, loc })
  el.props.push({ type: 7, name: 'bind', rawName: ':data-btn', arg: expression('data-btn', true), exp: expression(arg, false), modifiers: [], loc })
}

/** Vue template transform: whatever is shown by `v-if="… $btn('page.button')"` also says so in the HTML: data-btn="page.button". */
export const markButtons: NodeTransform = (root) => {
  if (root.type !== 0) return // once per template, on the way in, while the conditions are still as written
  const walk = (nodes: TemplateChildNode[]) => {
    for (const el of nodes) {
      if (el.type !== 1) continue
      const condition = el.props.find((p): p is DirectiveNode => p.type === 7 && ['if', 'else-if'].includes(p.name))
      const arg = condition?.exp?.type === 4 ? buttonOf(condition.exp.content) : null
      if (condition && arg) {
        const shown = el.tag === 'template' ? el.children.filter((c): c is ElementNode => c.type === 1) : [el]
        for (const s of shown) if (s.tag !== 'template' && s.tag !== 'slot') mark(s, arg, condition)
      }
      walk(el.children)
    }
  }
  walk(root.children)
}

/** Runs in <head>: hides the switched-off buttons by style, puts the photo frame on <html> (utils/photoFrames.ts `frameAttrs`) and swaps the page photo as soon as its <img> is read. */
export const SITE_STATE_BOOT = `(function(){try{
var s=window.__SITE_STATE;if(!s)return;
var c=document.createElement('style');c.id='site-buttons-off';
c.textContent=(s.hidden||[]).map(function(k){return '[data-btn="'+k+'"]{display:none!important}'}).join('');document.head.appendChild(c);
var f=s.frame,h=document.documentElement;if(f){var on=/^(logo|corners|line)$/.test(f.style),
at=function(n,v,y){y?h.setAttribute(n,v):h.removeAttribute(n)};
at('data-frame',f.style,on);at('data-frame-cards','',on&&f.cards!==false);at('data-frame-still','',on&&f.motion===false)}
var en=/^\\/en(\\/|$)/.test(location.pathname),slug=location.pathname.replace(/^\\/en(?=\\/|$)/,'').replace(/^\\/+|\\/+$/g,'')||'home',photos=s.photos||{};
if(!(slug in photos))return;
var p=photos[slug],o=new MutationObserver(swap);
function swap(){var i=document.querySelector('.page-hero__media>img,.hero__media>img');if(!i)return;o.disconnect();
var u=p?p.url:i.getAttribute('data-default');if(!u||i.getAttribute('src')===u)return;
i.removeAttribute('srcset');i.removeAttribute('sizes');i.src=u;if(i.className.indexOf('hero__slide')>-1)i.classList.toggle('hero__slide--own',!p);
if(p){i.style.objectPosition='';if(p.width)i.width=p.width;if(p.height)i.height=p.height;i.alt=(en&&p.alt_en)||p.alt_ar||''}}
o.observe(document.documentElement,{childList:true,subtree:true});
document.addEventListener('DOMContentLoaded',function(){swap();o.disconnect()})
}catch(e){}})()`.replace(/\n/g, '')
