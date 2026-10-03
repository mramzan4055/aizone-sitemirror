import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const here=path.dirname(fileURLToPath(import.meta.url));
const root=path.resolve(here,'../..');

class MockNode {
  constructor(type,page){this.type=type;this.parent=null;this.children=[];this.x=0;this.y=0;this.width=100;this.height=100;this.name=type;this.fills=[];this.effects=[];this.strokes=[];this.strokeWeight=0;this.topLeftRadius=0;this.topRightRadius=0;this.bottomRightRadius=0;this.bottomLeftRadius=0;this.opacity=1;this.clipsContent=false;this.layoutMode='NONE';this.layoutWrap='NO_WRAP';this.itemSpacing=0;this.counterAxisSpacing=0;this.paddingTop=0;this.paddingRight=0;this.paddingBottom=0;this.paddingLeft=0;this.layoutPositioning='AUTO';this.layoutSizingHorizontal='FIXED';this.layoutSizingVertical='FIXED';this.plugin=new Map();this.page=page;}
  setPluginData(k,v){this.plugin.set(k,String(v))}
  getPluginData(k){return this.plugin.get(k)||''}
  appendChild(n){if(n.parent&&n.parent.children)n.parent.children=n.parent.children.filter(x=>x!==n);n.parent=this;this.children.push(n)}
  remove(){if(this.parent&&this.parent.children)this.parent.children=this.parent.children.filter(x=>x!==this);this.parent=null}
  resize(w,h){this.width=w;this.height=h}
  async setReactionsAsync(v){this.reactions=v}
  setExplicitVariableModeForCollection(){}
}
class MockPage extends MockNode {constructor(){super('PAGE',null);this.selection=[]}}

function makeFigma(){
  const page=new MockPage();
  const messages=[];
  const add=n=>{page.appendChild(n);return n};
  const figma={
    root:{children:[page]},currentPage:page,
    ui:{onmessage:null,postMessage:m=>messages.push(m)},
    showUI(){},viewport:{scrollAndZoomIntoView(){}},
    async loadAllPagesAsync(){},
    createSection(){return add(new MockNode('SECTION',page))},
    createFrame(){return add(new MockNode('FRAME',page))},
    createText(){const n=add(new MockNode('TEXT',page));n.characters='';n.fontName={family:'Inter',style:'Regular'};n.fontSize=16;n.lineHeight={unit:'AUTO'};n.letterSpacing={unit:'PIXELS',value:0};n.textAlignHorizontal='LEFT';n.textCase='ORIGINAL';n.textDecoration='NONE';n.textAutoResize='HEIGHT';n.textTruncation='DISABLED';n.maxLines=null;n.paragraphIndent=0;n.textWrapStyle='AUTO';n.setRangeHyperlink=()=>{};n.setRangeFontName=()=>{};n.setRangeFontSize=()=>{};n.setRangeFills=()=>{};n.setRangeLineHeight=()=>{};n.setRangeLetterSpacing=()=>{};n.setRangeTextCase=()=>{};n.setRangeTextDecoration=()=>{};n.setRangeTextWrapStyle=()=>{};n.setRangeListOptions=()=>{};return n},
    createImage(){return{hash:'mock-image'}},
    async listAvailableFontsAsync(){return[{fontName:{family:'Inter',style:'Regular'}}]},
    async loadFontAsync(){},
    variables:{createVariableCollection(){throw new Error('not expected')},async getLocalVariableCollectionsAsync(){return[]},async getLocalVariablesAsync(){return[]}},
    async getLocalTextStylesAsync(){return[]},createTextStyle(){return{}},
    createComponentFromNode(){throw new Error('not expected')},
    get messages(){return messages}
  };
  return figma;
}

function node(id,children=[]){return{captureId:id,kind:'FRAME',name:id,source:{tag:'div',sourceIdentity:{semanticPath:id}},geometry:{x:0,y:0,width:200,height:100},stacking:{},layout:{web:{display:'block'},figmaHint:{type:'ABSOLUTE'}},sizing:{horizontal:'FIXED',vertical:'FIXED'},paints:[],borders:{},effects:[],transform:{opacity:1},clip:{clipsContent:false},text:null,media:null,states:[],interactions:[],motion:[],design:{},qa:{classification:'NATIVE_EXACT'},children}}
function doc(revision,rootNode){return{format:'SITEMIRROR_FIGMA',version:2,engineVersion:'5.0.0',projectId:'mock-project',captureRevision:revision,createdAt:'2026-10-02T00:00:00Z',settings:{components:'OFF',interactions:'OFF',motion:'OFF'},tokens:{authored:{},modes:['default']},assets:{},diagnostics:[],designSystem:{components:{groups:[],variants:[]},typography:{styles:[]}},screens:[{captureId:'screen_111111111111111111111111',route:'/',theme:'default',state:'default',viewport:{width:1440,height:900},root:rootNode}]}}
async function execute(figma,message){
  const code=fs.readFileSync(path.join(root,'figma-plugin/code.js'),'utf8');
  const context=vm.createContext({figma,__html__:'',console,URL,Uint8Array,ArrayBuffer,Map,Set,Math,Number,String,Boolean,JSON,Object,Array,RegExp,Promise,Error,Symbol});
  vm.runInContext(code,context,{filename:'figma-plugin/code.js'});
  await figma.ui.onmessage(message);
  const last=figma.messages.at(-1);
  if(last?.type==='ERROR') throw new Error(last.message);
  return last;
}
function findCapture(figma,id){let found=null;const walk=n=>{if(n.getPluginData?.('sitemirrorCaptureId')===id)found=n;for(const c of n.children||[])walk(c)};for(const p of figma.root.children)walk(p);return found}


test('offline plugin executes import and Smart update without duplicating moved stable IDs', async()=>{
  const figma=makeFigma();
  const b=node('node_bbbbbbbbbbbbbbbbbbbbbbbb');
  const a=node('node_aaaaaaaaaaaaaaaaaaaaaaaa',[b]);
  const root1=node('node_cccccccccccccccccccccccc',[a]);
  let r=await execute(figma,{type:'IMPORT_JSON',document:doc(1,root1),mode:'SMART'});
  assert.equal(r.type,'IMPORT_DONE');
  const b1=findCapture(figma,b.captureId);assert.ok(b1);assert.equal(findCapture(figma,a.captureId).children.includes(b1),true);
  const a2=node('node_aaaaaaaaaaaaaaaaaaaaaaaa',[]);
  const b2=node('node_bbbbbbbbbbbbbbbbbbbbbbbb');
  const root2=node('node_cccccccccccccccccccccccc',[a2,b2]);
  r=await execute(figma,{type:'IMPORT_JSON',document:doc(2,root2),mode:'SMART'});
  assert.equal(r.type,'IMPORT_DONE');
  const bAfter=findCapture(figma,b.captureId);assert.equal(bAfter,b1);
  assert.equal(bAfter.parent.getPluginData('sitemirrorCaptureId'),root2.captureId);
});

test('Smart update preserves a designer-edited layer deleted by source and records conflict',async()=>{
  const figma=makeFigma();
  const deleted=node('node_dddddddddddddddddddddddd');
  const root1=node('node_cccccccccccccccccccccccc',[deleted]);
  await execute(figma,{type:'IMPORT_JSON',document:doc(1,root1),mode:'SMART'});
  const layer=findCapture(figma,deleted.captureId);assert.ok(layer);layer.name='Designer keeps this';
  const root2=node('node_cccccccccccccccccccccccc',[]);
  const r=await execute(figma,{type:'IMPORT_JSON',document:doc(2,root2),mode:'SMART'});
  assert.equal(r.type,'IMPORT_DONE');
  assert.ok(findCapture(figma,deleted.captureId));
  assert.ok(r.result.conflicts>=1);
  assert.equal(layer.getPluginData('sitemirrorConflictGroups'),'["deleted-in-source"]');
});
