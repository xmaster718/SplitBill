<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) redirect('dashboard.php');
render_header('Главная');
?>
<section class="hero hero-grid">
  <div>
    <p class="eyebrow">Общие расходы без напряжения</p>
    <h1>Скидываемся легко — без неловких разговоров</h1>
    <p>Заведите группу, записывайте траты, а SplitBill подскажет, кто кому скидывается, и покажет, куда уходят деньги.</p>
    <p><a class="btn" href="<?= e(url('register.php')) ?>">Начать бесплатно</a>
       <a class="btn soft" href="<?= e(url('login.php')) ?>">У меня уже есть аккаунт</a></p>
  </div>
  <div class="mock" aria-hidden="true">
    <strong>Поездка на Кольсай</strong>
    <div class="list-row"><span class="person"><?= avatar(1, 'sm') ?>Алдияр</span><span class="pill mint">Вернут: 24 999 ₸</span></div>
    <div class="list-row"><span class="person"><?= avatar(0, 'sm') ?>Асия</span><span class="pill peach">Ваша часть: 6 000 ₸</span></div>
    <div class="list-row"><span class="person"><?= avatar(3, 'sm') ?>Диас</span><span class="pill plain">В расчёте</span></div>
  </div>
</section>
<div class="grid">
  <div class="card mint"><span class="feature-mark">01</span><h3>Группы для любых случаев</h3><p>Поездка, квартира, день рождения — у каждого повода свои люди и свой счёт.</p></div>
  <div class="card lav"><span class="feature-mark">02</span><h3>Чек на аватарках</h3><p>Перетащите друзей на строчки чека — кто что ел, тот за то и скидывается.</p></div>
  <div class="card peach"><span class="feature-mark">03</span><h3>Понятная статистика</h3><p>Когда, сколько и на что вы тратили — наглядные графики и категории.</p></div>
</div>
<?php render_footer();
