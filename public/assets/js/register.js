function initRegistration() {
  const form = document.getElementById('register-form');
  if (!form || form.dataset.initialized) return;
  form.dataset.initialized = '1';

  const steps = Array.from(form.querySelectorAll('.register-step'));
  const track = document.getElementById('register-track');
  const viewport = document.getElementById('register-viewport');
  const previous = document.getElementById('register-prev');
  const next = document.getElementById('register-next');
  const submit = document.getElementById('register-submit');
  const progress = document.getElementById('register-progress');
  let current = Math.min(steps.length - 1, Math.max(0, Number(form.dataset.initialStep) || 0));

  function updateHeight() {
    const style = getComputedStyle(viewport);
    const padding = (parseFloat(style.paddingTop) || 0) + (parseFloat(style.paddingBottom) || 0)
      + (parseFloat(style.borderTopWidth) || 0) + (parseFloat(style.borderBottomWidth) || 0);
    viewport.style.height = Math.ceil(steps[current].getBoundingClientRect().height + padding) + 'px';
  }

  function render(focus = false) {
    track.style.transform = `translateX(calc(-${current * 100}% - ${current * 24}px))`;
    steps.forEach((step, index) => {
      const active = index === current;
      step.inert = !active;
      step.setAttribute('aria-hidden', active ? 'false' : 'true');
    });

    document.getElementById('register-step-label').textContent = steps[current].dataset.title;
    document.getElementById('register-step-count').textContent = `${current + 1}/${steps.length}`;
    progress.setAttribute('aria-valuenow', String(current + 1));
    progress.querySelector('span').style.width = `${(current + 1) / steps.length * 100}%`;

    previous.hidden = current === 0;
    const topBack = document.querySelector('.register-back-login');
    if (topBack) {
      topBack.querySelector('span').textContent = current === 0
        ? 'Giriş ekranına dön'
        : 'Önceki aşamaya dön';
    }
    next.hidden = current === steps.length - 1;
    submit.hidden = current !== steps.length - 1;
    updateHeight();

    if (focus) {
      const legend = steps[current].querySelector('legend');
      legend.setAttribute('tabindex', '-1');
      legend.focus({ preventScroll: true });
    }
  }

  function validateInput(input) {
    input.setCustomValidity('');
    const value = input.value;

    if (input.required && input.type !== 'checkbox' && !value.trim()) {
      input.setCustomValidity('Bu alanı doldur.');
    } else if (input.name === 'username' && !/^[a-zA-Z][a-zA-Z0-9_.]{2,29}$/.test(value)) {
      input.setCustomValidity('Kullanıcı adı harfle başlayan 3–30 karakter olmalı; harf, rakam, nokta veya alt çizgi içerebilir.');
    } else if (input.name === 'email' && value.trim()) {
      if (input.validity.typeMismatch) {
        input.setCustomValidity('Geçerli bir e-posta adresi gir. Örnek: ad@ornek.com');
      }
    } else if (input.name === 'password' && value.length < 8) {
      input.setCustomValidity('Şifren en az 8 karakter olmalı.');
    } else if (input.name === 'password_confirmation' && value !== form.elements.password.value) {
      input.setCustomValidity('Şifreler eşleşmiyor.');
    } else if (input.name === 'privacy' && !input.checked) {
      input.setCustomValidity('Devam etmek için KVKK aydınlatma metnini okuduğunu onayla.');
    }

    return input.checkValidity();
  }

  function validateStep(index) {
    const inputs = Array.from(steps[index].querySelectorAll('input'));
    for (const input of inputs) {
      if (!validateInput(input)) {
        if (current !== index) {
          current = index;
          render();
        }
        input.reportValidity();
        return false;
      }
    }
    return true;
  }

  function goNext() {
    if (current < steps.length - 1 && validateStep(current)) {
      current++;
      render(true);
    }
  }

  document.querySelector('.register-back-login')?.addEventListener('click', event => {
    if (current > 0) {
      event.preventDefault();
      previous.click();
    }
  });

  next.addEventListener('click', goNext);
  previous.addEventListener('click', () => {
    if (current > 0) {
      current--;
      render(true);
    }
  });

  form.addEventListener('input', event => {
    if (event.target.matches('input')) event.target.setCustomValidity('');
    if (event.target.name === 'password') form.elements.password_confirmation.setCustomValidity('');
  });

  form.addEventListener('submit', event => {
    if (current < steps.length - 1) {
      event.preventDefault();
      goNext();
      return;
    }
    for (let i = 0; i < steps.length; i++) {
      if (!validateStep(i)) {
        event.preventDefault();
        return;
      }
    }
  });

  if ('ResizeObserver' in window) {
    const observer = new ResizeObserver(updateHeight);
    steps.forEach(step => observer.observe(step));
  }
  window.addEventListener('resize', updateHeight);
  render();
}
document.addEventListener('DOMContentLoaded', initRegistration);
document.addEventListener('mackbear:auth-content', initRegistration);
