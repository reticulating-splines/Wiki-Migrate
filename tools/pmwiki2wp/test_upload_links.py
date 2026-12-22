"""Run with python -m unittest discover -s tools/pmwiki2wp."""

import unittest
from unittest.mock import Mock, patch

import emdash_seed
import gutenberg
import pmwiki


class UploadLinkTests(unittest.TestCase):
    def test_fragment_is_not_part_of_the_upload_key(self):
        url = "/wp-content/uploads/Guide.pdf"
        media = {pmwiki.upload_key("", "Main/Guide.pdf"): {"url": url}}
        resolver = gutenberg.Resolver({}, media, {}, {})
        site = Mock()
        site.upload_file.side_effect = lambda path: path
        pt = emdash_seed.PT(site, {"Main/Guide.pdf": {"url": url}}, "")
        with patch.dict(pmwiki.SITE, hosts=["example.org"]):
            for source in ("Attach:Guide.pdf", "Uploads:Main/Guide.pdf",
                           "/wiki/uploads/Main/Guide.pdf",
                           "https://example.org/wiki/uploads/Main/Guide.pdf"):
                for fragment in ("", "#page=7", "#section/Two"):
                    with self.subTest(source=source, fragment=fragment):
                        ref = pmwiki.classify_url(source + fragment, "Main")
                        self.assertEqual(url + fragment, resolver.href(ref))
                        self.assertEqual(url + fragment, pt.href(ref))
        self.assertFalse(resolver.missing_media)
        self.assertFalse(pt.missing_media)
