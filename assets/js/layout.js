(function () {
  /*
   * Project root detection.
   * This script always lives at <project-root>/assets/js/layout.js, so the
   * project root is two folders above the script's own URL. This works the
   * same at the domain root (https://example.org/) and in a local subfolder
   * (http://localhost/OJMS_CSC445_GROUP3/), from root pages and from auth/.
   * data-root on <body> is kept only as a fallback.
   */
  const layoutScript =
    document.currentScript ||
    document.querySelector('script[src*="assets/js/layout.js"]');

  let root = document.body.dataset.root || "./";
  if (layoutScript && layoutScript.src) {
    try {
      root = new URL("../../", layoutScript.src).href;
    } catch (err) {
      /* keep the data-root fallback */
    }
  }

  /*
   * Footer stylesheet: loaded here so the footer's markup (this file) and
   * its styles (assets/css/footer.css) always travel together.
   * Bump FOOTER_CSS_VERSION after editing footer.css so browsers and the
   * host fetch the new file instead of a cached copy.
   */
  const FOOTER_CSS_VERSION = "2";
  if (!document.querySelector("link[data-footer-css]")) {
    const footerCss = document.createElement("link");
    footerCss.rel = "stylesheet";
    footerCss.href = `${root}assets/css/footer.css?v=${FOOTER_CSS_VERSION}`;
    footerCss.setAttribute("data-footer-css", "");
    document.head.appendChild(footerCss);
  }

  const links = [
    { key: "home", label: "Home", href: `${root}index.php` },
    { key: "about", label: "About", href: `${root}about.php` },
    { key: "current-issue", label: "Current Issue", href: `${root}current-issue.php` },
    { key: "archives", label: "Archives", href: `${root}archives.php` },
    { key: "contact-us", label: "Contact Us", href: `${root}contact.php` },
  ];

  const current = document.body.dataset.page;

  const navLinks = links
    .map(
      (l) =>
        `<a href="${l.href}"${l.key === current ? ' aria-current="page"' : ""}>${l.label}</a>`
    )
    .join("");

  const headerHTML = `
    <header class="site-header" id="siteHeader">
      <div class="container header-inner">
        <a class="brand" href="${root}index.php">
          <span class="brand-mark">O</span>
          <span>Journal of Applied Scholarship</span>
        </a>
        <button
          class="menu-toggle"
          id="menuToggle"
          type="button"
          aria-label="Toggle navigation menu"
          aria-expanded="false"
          aria-controls="siteNavWrapper"
        >
          <span class="hamburger-line" aria-hidden="true"></span>
          <span class="hamburger-line" aria-hidden="true"></span>
          <span class="hamburger-line" aria-hidden="true"></span>
        </button>
        <div class="nav-collapse" id="siteNavWrapper">
          <div class="nav-collapse-inner">
            <nav class="nav" id="siteNav" aria-label="Main">${navLinks}</nav>
            <div class="auth">
              <a class="btn btn-outline" href="${root}auth/login.php">Log in</a>
              <a class="btn btn-pill" href="${root}auth/register.php">Register</a>
            </div>
          </div>
        </div>
      </div>
    </header>`;

  // Footer quick links (only pages that exist in the project)
  const footerLinks = [
    { label: "Home", href: `${root}index.php` },
    { label: "About Us", href: `${root}about.php` },
    { label: "Current Issue", href: `${root}current-issue.php` },
    { label: "Archives", href: `${root}archives.php` },
    { label: "Submit Manuscript", href: `${root}author/submit-manuscript.php` },
    { label: "Contact Us", href: `${root}contact.php` },
  ]
    .map((l) => `<li><a href="${l.href}">${l.label}</a></li>`)
    .join("");

  const iconAttrs =
    'class="footer-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"';

  const icons = {
    email: `<svg ${iconAttrs}><rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="m3 7 9 6 9-6"></path></svg>`,
    phone: `<svg ${iconAttrs}><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>`,
  };

  // Journal contact details (same values as contact.php and index.php)
  const contact = {
    email: "contact@ojms.org",
    phoneDisplay: "+234 800 123 4567",
    phoneHref: "+2348001234567",
  };

  const footerHTML = `
    <footer class="site-footer">
      <div class="container">
        <div class="footer-grid">
          <section class="footer-col footer-about" aria-labelledby="footer-about-heading">
            <a class="footer-brand" href="${root}index.php">
              <span class="brand-mark" aria-hidden="true">O</span>
              <span class="footer-brand-text">
                <strong id="footer-about-heading">OJMS</strong>
                <span>Online Journal Management System</span>
              </span>
            </a>
            <p class="footer-description">
              The editorial platform of the Journal of Applied Scholarship, supporting manuscript
              submission, peer review and open-access publication of scholarly research.
            </p>
          </section>

          <nav class="footer-col" aria-labelledby="footer-links-heading">
            <h2 class="footer-heading" id="footer-links-heading">Quick Links</h2>
            <ul class="footer-links">${footerLinks}</ul>
          </nav>

          <section class="footer-col" aria-labelledby="footer-contact-heading">
            <h2 class="footer-heading" id="footer-contact-heading">Contact Information</h2>
            <ul class="footer-contact">
              <li>${icons.email}<a href="mailto:${contact.email}">${contact.email}</a></li>
              <li>${icons.phone}<a href="tel:${contact.phoneHref}">${contact.phoneDisplay}</a></li>
            </ul>
          </section>
        </div>

        <p class="copyright">&copy; ${new Date().getFullYear()} OJMS &middot; Academic publishing, made clear.</p>
      </div>
    </footer>`;

  const headerMount = document.getElementById("site-header");
  const footerMount = document.getElementById("site-footer");
  if (headerMount) headerMount.innerHTML = headerHTML;
  if (footerMount) footerMount.innerHTML = footerHTML;

  const header = document.getElementById("siteHeader");
  const toggle = document.getElementById("menuToggle");
  const navWrapper = document.getElementById("siteNavWrapper");

  if (header && toggle) {
    const closeMenu = () => {
      header.classList.remove("open");
      toggle.setAttribute("aria-expanded", "false");
    };

    toggle.addEventListener("click", () => {
      const isOpen = header.classList.toggle("open");
      toggle.setAttribute("aria-expanded", String(isOpen));
    });

    // Close mobile menu when any navigation or auth link is clicked
    if (navWrapper) {
      navWrapper.querySelectorAll("a").forEach((link) => {
        link.addEventListener("click", closeMenu);
      });
    }

    // Keyboard accessibility: close on Escape
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape" && header.classList.contains("open")) {
        closeMenu();
        toggle.focus();
      }
    });
  }
})();
