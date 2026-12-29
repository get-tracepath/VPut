"""Run from project root with the path to big_epa_cars.csv (US EPA).
https://raw.githubusercontent.com/rfordatascience/tidytuesday/master/data/2019/2019-10-15/big_epa_cars.csv
Convert US MPG and kWh/100 miles to L and kWh per 100 km respectively.
"""
import sys
import csv,re
from pathlib import Path
lines=set()
for r in csv.DictReader(open(sys.argv[1], encoding='utf-8')):
 fuel={'Regular Gasoline':'X','Premium Gasoline':'Z','Diesel':'D','Electricity':'EV'}.get(r['fuelType1'])
 if not fuel or int(r['year'])>=2000 and fuel!='EV':continue
 try: rates=[float(r[k+'E'])/1.609344 if fuel=='EV' else 235.214583/float(r[k+'08']) for k in ('city','highway','comb')]
 except (ValueError,ZeroDivisionError):continue
 if not all(.1<=x<=60 for x in rates):continue
 label=' '.join([r['make'],r['model'],r['year'],('EV' if fuel=='EV' else r['displ']+'L'),r['trany']]).strip()
 if len(label)>100:continue
 key=re.sub('[^a-z0-9]','',label.lower())
 lines.add('\t'.join([r['year'],key,label,fuel,*[f'{x:.1f}' for x in rates]]))
Path('resources/roadai/epa.tsv').write_text('\n'.join(sorted(lines,reverse=True))+'\n')
print(len(lines), min(lines), sum('\tEV\t' in l for l in lines))
