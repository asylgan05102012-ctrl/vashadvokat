import json,sys
s=sys.argv[1]
try:
    d=json.load(open(f'ps-{s}.json'))
    lh=d['lighthouseResult']; a=lh['audits']
    print(f'=== {s}: оценка', round(lh['categories']['performance']['score']*100))
    for k in ['first-contentful-paint','largest-contentful-paint','total-blocking-time','cumulative-layout-shift','speed-index','server-response-time','total-byte-weight','dom-size','bootup-time']:
        if k in a: print(' ',k,':',a[k].get('displayValue'))
    opps=[(v.get('details',{}).get('overallSavingsMs',0),k,v.get('title'),v.get('displayValue')) for k,v in a.items() if v.get('details',{}).get('type')=='opportunity']
    for ms,k,t,dv in sorted(opps,reverse=True)[:10]:
        print('  OPP',int(ms),'ms',k,'|',dv)
    for k in ['render-blocking-resources','unused-javascript','unused-css-rules','largest-contentful-paint-element','third-party-summary','uses-long-cache-ttl','offscreen-images','modern-image-formats','uses-responsive-images']:
        it=a.get(k,{}).get('details',{}).get('items',[])
        if it:
            print(' ',k)
            for i in it[:8]:
                print('    ',json.dumps({x:i.get(x) for x in ['url','wastedMs','wastedBytes','totalBytes','entity','blockingTime','transferSize','node'] if i.get(x) is not None},ensure_ascii=False)[:260])
except Exception as e:
    print(s,'ошибка',e, open(f'ps-{s}.json').read()[:300])
