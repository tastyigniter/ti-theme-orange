<div>
    @unless($hideMenuSearch)
        <div class="menu-search pb-4">
            @include('igniter-orange::includes.menu.search')
        </div>
    @endunless

    <div class="menu-list">
        @if (!$selectedCategorySlug && $isGrouped)
            @include('igniter-orange::includes.menu.grouped', ['groupedMenuItems' => $menuList])
        @else
            @include('igniter-orange::includes.menu.items', ['menuItems' => $menuList])
        @endif

        @if($itemsPerPage > 0)
            <div class="pagination-bar text-right">
                <div class="links">{{ $menuList->links('igniter-orange::pagination.simple_default') }}</div>
            </div>
        @endif
    </div>

    @if($selectedMenuId)
        <button
            x-data="OrangeShowSelectedMenuItemModal()"
            x-ref="selectedMenuItemTrigger"
            type="button"
            class="d-none"
            data-toggle="orange-modal"
            data-component="igniter-orange::cart-item-modal"
            data-arguments='{"menuId": {{ $selectedMenuId }}}'
        ></button>
    @endif
</div>

@script
<script>
    document.addEventListener('livewire:initialized', () => {
        document.querySelectorAll('[data-control="menu-item"]').forEach((el) => {
            el.addEventListener('click', (event) => {
                if (el.classList.contains('disabled')) {
                    event.preventDefault();
                    return;
                } else {
                    el.classList.add('disabled');
                }

                el.querySelectorAll('i').forEach((icon) => {
                    if (icon.hasAttribute('wire:loading.class')) {
                        icon.classList.add('fa-spinner', 'fa-spin');
                    }
                });
            });
        });
    })
    Livewire.hook('commit', ({respond}) => {
        respond(() => {
            document.querySelectorAll('[data-control="menu-item"]').forEach((el) => {
                el.classList.remove('disabled');
                el.querySelectorAll('i.fa-spin').forEach((icon) => {
                    if (icon.hasAttribute('wire:loading.class')) {
                        icon.classList.remove('fa-spinner', 'fa-spin');
                    }
                })
            });
        })
    });
    (function () {
        let scrollSpyTimer = null;

        document.addEventListener('activate.bs.scrollspy', function (e) {
            // Reset the timer for "final" activation
            clearTimeout(scrollSpyTimer);

            scrollSpyTimer = setTimeout(function () {
                const nav = document.getElementById('navbar-categories');
                const active = e.relatedTarget;

                if (!nav || !active) return;

                const left = active.getBoundingClientRect().left - nav.getBoundingClientRect().left;
                const right = left + active.offsetWidth;

                if (left < 0 || right > nav.clientWidth) {
                    active.scrollIntoView({
                        behavior: 'smooth',
                        inline: 'center',
                        block: 'nearest'
                    });
                }
            }, 250); // Delay tuned: waits for scrolling & anchor snapping to settle
        });

        // Keep last active nav-link highlighted when no section is in view
        let lastActive = null;
        document.addEventListener('activate.bs.scrollspy', e => {
            lastActive = e.relatedTarget;
        });
        document.addEventListener('scroll', () => {
            if (!document.querySelector('#navbar-categories .nav-link.active') && lastActive) {
                lastActive.classList.add('active');
            }
        });

        // Smooth scroll to anchor links
        document.querySelectorAll('a[href*="#"]:not([href="#"])').forEach((link) => {
            link.addEventListener('click', function (event) {
                if (location.pathname.replace(/^\//, '') == this.pathname.replace(/^\//, '') && location.hostname == this.hostname) {
                    const hash = decodeURIComponent(this.hash.slice(1));
                    const target = document.getElementById(hash) || document.getElementsByName(hash)[0];
                    if (target) {
                        const offset = document.querySelector('.sticky-top')?.offsetHeight || 0;
                        window.scrollTo({
                            top: target.getBoundingClientRect().top + window.scrollY - offset,
                            behavior: 'smooth',
                        });

                        const onScrollEnd = () => {
                            target.querySelectorAll('[data-bs-toggle="collapse"].collapsed').forEach((toggle) => toggle.click());
                            const spyEl = target.closest('[data-bs-spy="scroll"]');
                            const spy = spyEl ? bootstrap.ScrollSpy.getInstance(spyEl) : null;
                            if (spy) spy.refresh();
                        };

                        if ('onscrollend' in window) {
                            window.addEventListener('scrollend', onScrollEnd, {once: true});
                        } else {
                            setTimeout(onScrollEnd, 500);
                        }
                    }

                    event.preventDefault();
                    event.stopPropagation();
                }
            });
        });
    })();
</script>
@endscript
