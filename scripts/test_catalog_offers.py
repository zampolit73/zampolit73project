import unittest,json
import catalog_offers as f
URL='https://lapsi.ru/catalog/goods/example-item/'
def markup(av='InStock',price=21900,url=URL,unit='RUB',title='Example'):
    return '<html><script type="application/ld+json">'+json.dumps({'@type':'Product','name':title,'offers':{'@type':'Offer','availability':'https://schema.org/'+av,'price':price,'priceCurrency':unit,'url':url}})+'</script></html>'
class OffersTest(unittest.TestCase):
    def test_confirmation(self):
        self.assertTrue(f.parse(markup(),URL)['stock'])
        self.assertFalse(f.parse(markup('OutOfStock'),URL)['stock'])
        self.assertEqual(f.parse(markup(url=URL+'444/'),URL)['price'],21900)
    def test_sku_is_explicit(self):
        def with_sku(product,offer):
            return markup().replace('"name":', '"sku": '+json.dumps(product)+', "name":').replace(
                '"availability":', '"sku": '+json.dumps(offer)+', "availability":')
        for pair in [('123456789',None),(None,123456789),('123456789',123456789)]:
            self.assertEqual(f.parse(with_sku(*pair),URL)['sku'],'123456789')
        for pair in [('123456789','987654321'),('unknown',None),(None,None)]:
            self.assertNotIn('sku',f.parse(with_sku(*pair),URL))
        old={URL:dict(f.parse(with_sku('123456789',None),URL),price=41000)}
        current=f.refresh([URL],old,lambda u,r=False:'' if r else with_sku('987654321',None),lambda _:None)
        self.assertNotIn('was',current[URL])
    def test_rejections(self):
        for html in (markup(price=0),markup(price=10),markup(unit='USD'),markup('PreOrder'),markup(url=URL+'wrong/'),markup()+markup(),'<div>in stock</div>'):
            with self.assertRaises(ValueError):f.parse(html,URL)
        for url in ('http://lapsi.ru/catalog/goods/item/','https://example.org/catalog/goods/test/','https://lapsi.ru/catalog/goods/../x',URL+'?url=other'):
            with self.assertRaises(ValueError):f.target(url)
    def test_history_and_errors(self):
        old={URL:dict(f.parse(markup('OutOfStock',28000),URL),at=f.today())}
        current=f.refresh([URL],old,lambda u,r=False:'' if r else markup(),lambda delay:None)
        self.assertEqual(current[URL]['was'],28000)
        self.assertFalse(current[URL]['before'])
        other=f.refresh([URL],old,lambda u,r=False:'' if r else markup(title='Another colour'),lambda delay:None)
        self.assertNotIn('was',other[URL])
        self.assertTrue(f.merge([URL],old,{})['entries'][URL]['failed'])
        self.assertEqual(f.refresh([URL],{},lambda u,r=False:'User-agent: *\nDisallow: /' if r else markup(),lambda delay:None),{})
if __name__=='__main__':unittest.main()
