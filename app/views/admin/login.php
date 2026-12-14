<div class="login-container">
    <div class="login-card">
        <div class="login-logo">
            <img src="<?= h(asset_url('assets/admin/images/shopagg-icon.svg')) ?>" alt="SHOPAGG" class="mx-auto mb-3 h-14 w-14 rounded-2xl shadow-sm">
            <h1>SHOPAGG CMS</h1>
            <p>思普艾格 · 免费开源建站系统</p>
        </div>

        <?php if (!empty($error)): ?>
            <div role="alert" class="mb-5 flex items-start gap-3 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-3 text-sm text-rose-700 shadow-sm">
                <span class="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-rose-100 text-rose-600">
                    <i class="fas fa-exclamation-circle text-xs"></i>
                </span>
                <div class="flex-1 leading-relaxed font-medium"><?= h((string)$error) ?></div>
                <button type="button" class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-rose-400 transition hover:bg-rose-100 hover:text-rose-600" data-dismiss-parent aria-label="关闭提示">
                    <i class="fas fa-times text-xs"></i>
                </button>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= url('/admin/login'); ?>" class="login-form">
            <div class="space-y-5 mb-2">
                <div>
                    <label class="mb-2 block text-sm font-semibold text-slate-700">用户名</label>
                    <div class="relative">
                        <input class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 pl-11 text-sm text-slate-800 shadow-sm outline-none transition focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100" name="username" value="<?= h((string)($username ?? '')) ?>" placeholder="请输入用户名" required<?= empty($error) ? ' autofocus' : '' ?>>
                        <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-slate-400">
                            <i class="fas fa-user"></i>
                        </span>
                    </div>
                </div>
                <div>
                    <label class="mb-2 block text-sm font-semibold text-slate-700">密码</label>
                    <div class="relative">
                        <input class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 pl-11 text-sm text-slate-800 shadow-sm outline-none transition focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100" type="password" name="password" placeholder="请输入密码" required<?= !empty($error) ? ' autofocus' : '' ?>>
                        <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-slate-400">
                            <i class="fas fa-lock"></i>
                        </span>
                    </div>
                </div>
            </div>
            <button class="login-btn mt-6 inline-flex w-full items-center justify-center gap-2 rounded-2xl bg-indigo-600 px-4 py-3 text-sm font-semibold text-white shadow-lg shadow-indigo-500/30 transition hover:-translate-y-0.5 hover:shadow-indigo-500/40" type="submit">
                <span class="inline-flex h-5 w-5 items-center justify-center mr-2"><i class="fas fa-sign-in-alt"></i></span>
                登录
            </button>
        </form>

        

        <div class="login-footer">
            <a href="<?= url('/') ?>">
                <span class="inline-flex h-5 w-5 items-center justify-center"><i class="fas fa-arrow-left"></i></span>
                返回网站首页
            </a>
        </div>

        
    </div>
</div>