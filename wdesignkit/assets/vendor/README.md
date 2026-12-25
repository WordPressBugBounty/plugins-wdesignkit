Third-party libraries bundled with WDesignKit
=============================================

These files let widgets built with the WDesignKit widget builder load common
libraries from this plugin instead of a third-party CDN. Widgets reference them
with `wdkit-lib://<lib>/<version>/<file>` URLs, and known CDN URLs of the same
files are rewritten to these copies at enqueue time
(includes/widget-load/class-wdkit-library-map.php).

Every file is byte-identical to the file published in the package below; the
SHA-256 of each shipped file is listed at the end. Each folder carries the
library's licence file.

| Folder                    | Library             | Licence                                   | Source |
|---------------------------|---------------------|-------------------------------------------|--------|
| fontawesome/ (root)       | Font Awesome Free 6.7.2 | Icons CC BY 4.0, fonts SIL OFL 1.1, code MIT | https://registry.npmjs.org/@fortawesome/fontawesome-free/-/fontawesome-free-6.7.2.tgz |
| fontawesome/6.5.1         | Font Awesome Free 6.5.1 | Icons CC BY 4.0, fonts SIL OFL 1.1, code MIT | https://registry.npmjs.org/@fortawesome/fontawesome-free/-/fontawesome-free-6.5.1.tgz |
| fontawesome/7.0.1         | Font Awesome Free 7.0.1 | Icons CC BY 4.0, fonts SIL OFL 1.1, code MIT | https://registry.npmjs.org/@fortawesome/fontawesome-free/-/fontawesome-free-7.0.1.tgz |
| slick-carousel/1.8.1      | slick 1.8.1         | MIT        | https://registry.npmjs.org/slick-carousel/-/slick-carousel-1.8.1.tgz (https://github.com/kenwheeler/slick) |
| owl-carousel/2.3.4        | Owl Carousel 2.3.4  | MIT        | https://registry.npmjs.org/owl.carousel/-/owl.carousel-2.3.4.tgz (https://github.com/OwlCarousel2/OwlCarousel2) |
| swiper/5.4.5              | Swiper 5.4.5        | MIT        | https://registry.npmjs.org/swiper/-/swiper-5.4.5.tgz (https://github.com/nolimits4web/swiper) |
| swiper/11.2.10            | Swiper 11.2.10      | MIT        | https://registry.npmjs.org/swiper/-/swiper-11.2.10.tgz |
| lenis/1.3.3               | Lenis 1.3.3         | MIT        | https://registry.npmjs.org/lenis/-/lenis-1.3.3.tgz (https://github.com/darkroomengineering/lenis) |
| split-type/0.3.3          | SplitType 0.3.3     | ISC        | https://registry.npmjs.org/split-type/-/split-type-0.3.3.tgz (https://github.com/lukePeavey/SplitType) |
| pdfjs/2.11.338            | PDF.js 2.11.338     | Apache-2.0 | https://registry.npmjs.org/pdfjs-dist/-/pdfjs-dist-2.11.338.tgz (https://github.com/mozilla/pdf.js) |
| tilt/1.0.3                | Tilt.js 1.0.3       | MIT        | tilt.jquery.js: https://registry.npmjs.org/tilt.js/-/tilt.js-1.0.3.tgz (dest/tilt.jquery.js); tilt.jquery.min.js: the 1.0.3 build published on cdnjs (https://cdnjs.com/libraries/tilt.js/1.0.3); https://github.com/gijsroge/tilt.js |

Notes
- Swiper 11.2.10 is the latest 11.x release. It stands in for the unversioned
  https://cdn.jsdelivr.net/npm/swiper/swiper-bundle.min.(js|css) URL, which
  always serves whatever version is newest on npm. Widgets that need another
  major version should reference that version explicitly.
- PDF.js derives its worker URL from the pdf.min.js location, so
  pdf.worker.min.js sits next to it.
- Minified files are the vendors' own builds; the human-readable sources are
  at the source URLs above.
- Not bundled: GSAP (GreenSock "Standard No Charge" licence, not
  GPL-compatible) and Lenis 0.2.28 from studio-freight/lenis (that release
  carries no licence). Widgets that reference those URLs keep loading them
  from the URL their author entered.

SHA-256
-------
    c22cfb6520a7fdbb738632834019acf47c78b1279462c0eb4cb83bae83ecb5a7  ./fontawesome/6.5.1/css/all.min.css
    5656d596bc597165a42182f67b2b9f17d2ae47a9e3ef1b042b9a729739730705  ./fontawesome/6.5.1/webfonts/fa-brands-400.ttf
    3a8924cd5203a28628716aedb5cef0943da4c3b44e3ffcee90ab06387b41c490  ./fontawesome/6.5.1/webfonts/fa-brands-400.woff2
    5d02dc9b858e3c85a794f87e379857f4fedc4e26cf15001714a9a0e0b1d2294d  ./fontawesome/6.5.1/webfonts/fa-regular-400.ttf
    2bccecf0bc7e96cd5ce4003abeb3ae9ee4a3d19158c4e6edfd2df32d2f0d5721  ./fontawesome/6.5.1/webfonts/fa-regular-400.woff2
    fbbf06d7437aa30f3cd44c968380193545a8fc3eadfb7ad897bbb101eefec5a2  ./fontawesome/6.5.1/webfonts/fa-solid-900.ttf
    9fc85f3a4544ab0d570c7f8f9bbb88db8d92c359b2707580ea8b07c75673eae2  ./fontawesome/6.5.1/webfonts/fa-solid-900.woff2
    09663a36fc05e7190af8324b855105c5bb511ad94f94b81b34afee503279eca2  ./fontawesome/6.5.1/webfonts/fa-v4compatibility.ttf
    4d4a2d7fd1c6684845cb174fdd7fc073bd64cb741286fb247f8b76c2b7b852c4  ./fontawesome/6.5.1/webfonts/fa-v4compatibility.woff2
    f6c5904966ef29cecdbc1d8d87240ac0fd595532db6475143e0e220924c688d0  ./fontawesome/7.0.1/css/all.min.css
    34ce05b1507e4f0f9d3108eb397855d72fbc8cfad6fb93ae8af1716fb312f59e  ./fontawesome/7.0.1/webfonts/fa-brands-400.woff2
    a4b951c0f582686a6b73f4e0ec29dbd7437daa7e26a512d8015b74d9ec798ea6  ./fontawesome/7.0.1/webfonts/fa-regular-400.woff2
    ff6d96ef6f1b29124a8daa657809d480d7278401ab16320fdb3edf0b658d6492  ./fontawesome/7.0.1/webfonts/fa-solid-900.woff2
    bf8814728ae830c49c1a424519737912526396d5b6ece2aecf2cbb919f10be10  ./fontawesome/7.0.1/webfonts/fa-v4compatibility.woff2
    39017b276da179d72743a744f4e92bc00381b8c4f01fda7bc59666118d4374c4  ./lenis/1.3.3/dist/lenis.css
    27e77cc0408c7c38b0f07d16a322676be9d76b95c9dc1b18bd527a62cbc0a02f  ./lenis/1.3.3/dist/lenis.min.js
    0218fcc589e40339afb0fb6c42d25980d9bdca4660fa51f122b46663ea59d948  ./owl-carousel/2.3.4/assets/ajax-loader.gif
    aaf08be6ae4ed211293a6d4280e2d052e1f332eb0066a0dc0192fd8a3a9f39d2  ./owl-carousel/2.3.4/assets/owl.carousel.css
    521410e1fc44780061e09adc980275fb5ea277fd5d9e538454214ec4379ff4bc  ./owl-carousel/2.3.4/assets/owl.carousel.min.css
    9d7055ec6af6954d2df80c0ab274b4e4362dcd9f35a184d74ba923ecb0501df3  ./owl-carousel/2.3.4/assets/owl.theme.default.css
    924b0dc630d1c5dff9fa31aead9509775b1d476bfe0a5ac2977b2f11205a26ac  ./owl-carousel/2.3.4/assets/owl.theme.default.min.css
    5e2f3cf669603452752f20e297045c15eb8260141452d09bc45f3f0f60f120fd  ./owl-carousel/2.3.4/assets/owl.theme.green.css
    c403e2c9a60bb09911a7c5711308bd0a5e6a3f1caa2ced14e5a270c9146238a0  ./owl-carousel/2.3.4/assets/owl.theme.green.min.css
    0436045686fddf10ccbbe2568e0cbffb457e7de7d43d1115c0056e81e97149ff  ./owl-carousel/2.3.4/assets/owl.video.play.png
    db9d6cf3c1c4b047c62f646e7d9991c06a212931c362bf53f9a2406b30f09466  ./owl-carousel/2.3.4/owl.carousel.js
    a53c43f834b32309b084ea9314df8307e9c78cee2202c6e07f216ae4ae5b704d  ./owl-carousel/2.3.4/owl.carousel.min.js
    c2a2479a99e7fb9d92dad6f018ae4b929167acfb0301eeb3cba1f8bf6ab1abb3  ./pdfjs/2.11.338/pdf.min.js
    c9674f9375ff9fd3a3738291b8bee913a712e8b05de1757b60c2edbf3038a084  ./pdfjs/2.11.338/pdf.worker.min.js
    e7b44c86b050fca766a96ddac2d0932af0126da6f2305280342d909168dcce6b  ./slick-carousel/1.8.1/ajax-loader.gif
    06d80cf01250132fd1068701108453feee68854b750d22c344ffc0de395e1dcb  ./slick-carousel/1.8.1/fonts/slick.eot
    12459f221a0b787bf1eaebf2e4c48fca2bd9f8493f71256c3043e7a0c7e932f6  ./slick-carousel/1.8.1/fonts/slick.svg
    37bc99cfdbbc046193a26396787374d00e7b10d3a758a36045c07bd8886360d2  ./slick-carousel/1.8.1/fonts/slick.ttf
    26726bac4060abb1226e6ceebc1336e84930fe7a7af1b3895a109d067f5b5dcc  ./slick-carousel/1.8.1/fonts/slick.woff
    7adaf08052c6a6a0f8a0d0055b4f191fd07389fe41c972b69573472b2ecb406a  ./slick-carousel/1.8.1/slick-theme.css
    de1e399b07289f3b0a8d35142e363e128124a1185770e214e25e58030dad48e5  ./slick-carousel/1.8.1/slick.css
    9baa573e4378873b7ac81ccb1d954ce9bb2b1a933947ad3012263ddc604d8505  ./slick-carousel/1.8.1/slick.js
    0c7178cc6ca34fb18e30f070a5e7a1c287b2d7ccfcba2cfdf06e0f46eda55740  ./slick-carousel/1.8.1/slick.min.js
    3a666791c53b33ccfc0bda51b1f6683fc76b35140ec5060f3c6bc8d5a9e7fbb4  ./split-type/0.3.3/umd/index.min.js
    74ca6aae5468dbc924790c3b4d219a089b90a34bad53a0f7ca3a73e73b6f5ab8  ./swiper/11.2.10/swiper-bundle.min.css
    985f1224c0eeec99d367a9db35e58e44b21e7eb9ce45831b15b4c108e41fd97f  ./swiper/11.2.10/swiper-bundle.min.js
    906ba97c9e3365be3f9b418f3d56349e0ec5c128d99b5134c0c586d5a4586f09  ./swiper/5.4.5/css/swiper.min.css
    36231d9ccbf4581029b3733c99c07b587ce56a7113b74ae7c0c0a083aec38029  ./swiper/5.4.5/js/swiper.min.js
    a871fa328f5ed151b570b13246a22f2d33b919b7c70e49cffe4c4cdbc951111b  ./tilt/1.0.3/tilt.jquery.js
    d41e718d8a15c97b5487a0004cb08d8a2283beb8ec85b7cec2b5f0000db7ccf0  ./tilt/1.0.3/tilt.jquery.min.js
