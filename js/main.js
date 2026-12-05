/* =====================================================
   TechAid Technology WEBSITE - MAIN JAVASCRIPT FILE
   এই ফাইলে সব ইন্টারেক্টিভ ফিচার আছে
===================================================== */

document.addEventListener('DOMContentLoaded', function () {

  /* ===== AOS INIT (স্ক্রল অ্যানিমেশন) ===== */
  if (typeof AOS !== 'undefined') {
    AOS.init({
      duration: 800,
      once: true,
      offset: 80,
      easing: 'ease-in-out'
    });
  }

  /* ===== MOBILE MENU TOGGLE ===== */
  const menuBtn = document.getElementById('menu-toggle-btn');
  const closeBtn = document.getElementById('menu-close-btn');
  const mobileMenu = document.getElementById('mobile-menu');
  const mobileOverlay = document.getElementById('mobile-overlay');

  function openMobileMenu() {
    mobileMenu.classList.add('open');
    mobileOverlay.classList.add('open');
    document.body.style.overflow = 'hidden';
  }

  function closeMobileMenu() {
    mobileMenu.classList.remove('open');
    mobileOverlay.classList.remove('open');
    document.body.style.overflow = '';
  }

  if (menuBtn) menuBtn.addEventListener('click', openMobileMenu);
  if (closeBtn) closeBtn.addEventListener('click', closeMobileMenu);
  if (mobileOverlay) mobileOverlay.addEventListener('click', closeMobileMenu);

  // মোবাইল মেনুর যেকোনো লিংকে ক্লিক করলে মেনু বন্ধ হয়ে যাবে
  document.querySelectorAll('.mobile-nav-link').forEach(function (link) {
    link.addEventListener('click', closeMobileMenu);
  });

  /* ===== ACTIVE PAGE HIGHLIGHTING (অটো ডিটেক্ট) ===== */
  const currentPage = window.location.pathname.replace(/\/$/, '') || '/';

  document.querySelectorAll('.nav-link, .mobile-nav-link').forEach(function (link) {
    const linkPage = link.getAttribute('href').replace(/\/$/, '') || '/';
    if (linkPage === currentPage) {
      link.classList.add('active');
    }
  });

  /* ===== NAVBAR SHADOW ON SCROLL ===== */
  const navbar = document.getElementById('navbar');
  function updateNavbarOnScroll() {
    if (navbar) {
      if (window.scrollY > 20) {
        navbar.classList.add('shadow-md');
      } else {
        navbar.classList.remove('shadow-md');
      }
      if (document.body.classList.contains('home-page') || document.body.classList.contains('inner-page')) {
        navbar.classList.toggle('navbar-visible', window.scrollY > 80);
      }
    }
  }
  window.addEventListener('scroll', updateNavbarOnScroll);
  updateNavbarOnScroll();

  /* ===== HERO IMAGE SLIDER (হোম পেজে) ===== */
  const heroSlider = document.getElementById('hero-slider');
  if (heroSlider) {
    const slides = heroSlider.querySelectorAll('.hero-slide');
    const dots = heroSlider.querySelectorAll('.slider-dot');
    const heroCopySlides = document.querySelectorAll('.hero-copy-slide');
    const previousButton = heroSlider.querySelector('.slider-arrow-prev');
    const nextButton = heroSlider.querySelector('.slider-arrow-next');
    let activeSlide = 0;
    let sliderTimer;

    function showSlide(index) {
      activeSlide = (index + slides.length) % slides.length;
      slides.forEach(function (slide, slideIndex) {
        slide.classList.toggle('is-active', slideIndex === activeSlide);
      });
      heroCopySlides.forEach(function (copySlide, copyIndex) {
        copySlide.classList.toggle('is-active', copyIndex === activeSlide);
      });
      dots.forEach(function (dot, dotIndex) {
        const isActive = dotIndex === activeSlide;
        dot.classList.toggle('is-active', isActive);
        dot.setAttribute('aria-selected', isActive ? 'true' : 'false');
      });
    }

    function startSlider() {
      clearInterval(sliderTimer);
      sliderTimer = setInterval(function () {
        showSlide(activeSlide + 1);
      }, 5000);
    }

    if (previousButton) previousButton.addEventListener('click', function () {
      showSlide(activeSlide - 1);
      startSlider();
    });
    if (nextButton) nextButton.addEventListener('click', function () {
      showSlide(activeSlide + 1);
      startSlider();
    });
    dots.forEach(function (dot, dotIndex) {
      dot.addEventListener('click', function () {
        showSlide(dotIndex);
        startSlider();
      });
    });
    heroSlider.addEventListener('mouseenter', function () { clearInterval(sliderTimer); });
    heroSlider.addEventListener('mouseleave', startSlider);
    startSlider();
  }

  /* ===== BACK TO TOP BUTTON ===== */
  const backToTopBtn = document.getElementById('back-to-top');
  if (backToTopBtn) {
    window.addEventListener('scroll', function () {
      if (window.scrollY > 400) {
        backToTopBtn.classList.add('show');
      } else {
        backToTopBtn.classList.remove('show');
      }
    });

    backToTopBtn.addEventListener('click', function () {
      window.scrollTo({ top: 0, behavior: 'smooth' });
    });
  }

  /* ===== SMOOTH SCROLL FOR ANCHOR LINKS (#) ===== */
  document.querySelectorAll('a[href^="#"]').forEach(function (anchor) {
    anchor.addEventListener('click', function (e) {
      const targetId = this.getAttribute('href');
      if (targetId.length > 1) {
        const targetEl = document.querySelector(targetId);
        if (targetEl) {
          e.preventDefault();
          targetEl.scrollIntoView({ behavior: 'smooth' });
        }
      }
    });
  });

  /* ===== SECONDARY CONTACT NUMBER ===== */
  const secondaryPhone = '01709-776219';
  const footerPhoneList = Array.from(document.querySelectorAll('#footer ul')).find(function (list) {
    return list.textContent.indexOf('01980884541') !== -1;
  });

  if (footerPhoneList && footerPhoneList.textContent.indexOf(secondaryPhone) === -1) {
    const primaryPhoneItem = Array.from(footerPhoneList.querySelectorAll('li')).find(function (item) {
      return item.querySelector('a[href^="tel:"]');
    });

    if (primaryPhoneItem) {
      const secondaryPhoneItem = primaryPhoneItem.cloneNode(true);
      const phoneLink = secondaryPhoneItem.querySelector('a[href^="tel:"]');
      phoneLink.href = 'tel:+8801709776219';
      phoneLink.textContent = secondaryPhone;
      primaryPhoneItem.after(secondaryPhoneItem);
    }
  }

  /* ===== CONTACT FORM VALIDATION (contact.html এ ব্যবহৃত) ===== */
  const contactForm = document.getElementById('contact-form');

  const livePhoneInput = document.getElementById('phone');
  if (livePhoneInput) {
    livePhoneInput.addEventListener('input', function () {
      const cleaned = this.value.replace(/\D/g, '').slice(0, 11);
      if (this.value !== cleaned) this.value = cleaned;
    });
  }

  if (contactForm) {
    const formStatus = new URLSearchParams(window.location.search).get('sent');
    const successMessage = document.getElementById('form-success-msg');
    if (formStatus === '1' && successMessage) {
      successMessage.innerHTML = '<i class="fa-solid fa-circle-check mr-2"></i>Thank you! Your message has been sent successfully.';
      successMessage.style.display = 'block';
    } else if (formStatus === '0' && successMessage) {
      successMessage.className = 'bg-red-50 border border-red-200 text-red-700 p-4 rounded-lg mb-5';
      successMessage.innerHTML = '<i class="fa-solid fa-circle-exclamation mr-2"></i>We could not send your message. Please try again or email us directly.';
      successMessage.style.display = 'block';
    }

    contactForm.addEventListener('submit', function (e) {
      const submitsToPhp = contactForm.getAttribute('action') === 'contact.php';
      if (submitsToPhp) e.preventDefault();
      let isValid = true;

      // নাম চেক
      const nameInput = document.getElementById('name');
      const nameError = document.getElementById('name-error');
      if (nameInput.value.trim() === '') {
        nameInput.classList.add('invalid');
        nameError.style.display = 'block';
        isValid = false;
      } else {
        nameInput.classList.remove('invalid');
        nameError.style.display = 'none';
      }

      // ইমেইল চেক
      const emailInput = document.getElementById('email');
      const emailError = document.getElementById('email-error');
      const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
      if (!emailPattern.test(emailInput.value.trim())) {
        emailInput.classList.add('invalid');
        emailError.style.display = 'block';
        isValid = false;
      } else {
        emailInput.classList.remove('invalid');
        emailError.style.display = 'none';
      }

      // ফোন চেক
      const phoneInput = document.getElementById('phone');
      const phoneError = document.getElementById('phone-error');
      const phonePattern = /^01[3-9]\d{8}$/;
      if (!phonePattern.test(phoneInput.value.trim())) {
        phoneInput.classList.add('invalid');
        phoneError.style.display = 'block';
        isValid = false;
      } else {
        phoneInput.classList.remove('invalid');
        phoneError.style.display = 'none';
      }

      // মেসেজ চেক
      const messageInput = document.getElementById('message');
      const messageError = document.getElementById('message-error');
      if (messageInput.value.trim() === '') {
        messageInput.classList.add('invalid');
        messageError.style.display = 'block';
        isValid = false;
      } else {
        messageInput.classList.remove('invalid');
        messageError.style.display = 'none';
      }

      if (isValid) {
        if (submitsToPhp) {
          contactForm.submit();
          return;
        }
        // ফর্ম সফলভাবে সাবমিট হয়েছে - এখানে backend/API যোগ করতে পারেন
        document.getElementById('form-success-msg').style.display = 'block';
        contactForm.reset();
        setTimeout(function () {
          document.getElementById('form-success-msg').style.display = 'none';
        }, 5000);
      }
    });
  }

});

