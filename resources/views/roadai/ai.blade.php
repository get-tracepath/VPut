<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>ИИ-помощник · RoadAI / VPut</title>
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="robots" content="noindex,nofollow">
  <link rel="stylesheet" href="{{ asset('roadai-assets/css/assistant.css') }}">
  <link rel="stylesheet" href="{{ asset('roadai-assets/fonts/assistant/icons.css') }}">
  <script type="module" src="{{ asset('roadai-assets/js/ai.js?v=12') }}"></script>
</head>
<body data-location-user="{{ auth()->id() }}" data-page="ra.ai" data-drivers="{{ route('ra.drivers') }}" data-plan="{{ route('ra.plan') }}" data-ask="{{ route('ra.ai') }}" data-clear="{{ route('ra.clear') }}">
  <div id="state" hidden data-chats="{{ json_encode($chats, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) }}">Привет! Я помощник VPut. Откуда и куда хотите поехать? Укажите даты, бюджет и число пассажиров. @if(!$aiConfigured)Сейчас доступны только встроенные ответы и справка по сервису.@endif</div>
  <noscript>
    Для отправки сообщений включите JavaScript.
    @foreach($chats as $dialog)
      @foreach($dialog as $turn)
        <p>{{ $turn['question'] }}</p><p>{{ $turn['answer'] }}</p>
        @if(count($turn['points'] ?? []) >= 2)
          <p data-ai-points>{{ implode(' → ', array_column($turn['points'], 'name')) }}</p>
        @elseif(!empty($turn['routeDraft']))
          <p>Нужно уточнить точку — {{ implode(' → ', array_column($turn['routeDraft'], 'name')) }}</p>
        @endif
        @foreach($turn['alternatives'] ?? [] as $option)
          <p data-ai-alternative>{{ $option['destination'] }} · {{ $option['reason'] }}</p>
        @endforeach
      @endforeach
    @endforeach
  </noscript>
  <div id="appShell">
    <header class="glass-surface border-b hairline-border shrink-0 z-30">
      <div class="px-4 sm:px-6 h-16 flex items-center justify-between gap-3">
        <div class="flex items-center gap-2.5 shrink-0">
          <button id="mobileMenuBtn" data-action="openMobileDrawer" title="История чатов" class="md:hidden w-9 h-9 rounded-full bg-slate-900/[0.04] hover:bg-slate-900/[0.08] text-slate-700 flex items-center justify-center transition">
            <i class="fa-solid fa-bars text-sm"></i>
          </button>
          <a href="{{ route('ra.home') }}"  class="flex items-center gap-2.5 shrink-0">
            <span class="w-9 h-9 rounded-2xl bg-brand text-white flex items-center justify-center shadow-sm">
              <i class="fa-solid fa-compass text-[17px]"></i>
            </span>
            <span class="text-[18px] font-extrabold tracking-tight text-slate-900">VPut</span>
          </a>
        </div>
        <nav id="desktopNav" class="hidden lg:flex items-center gap-1 bg-slate-900/[0.04] p-1 rounded-full">
          <a href="{{ route('ra.plan') }}" class="px-3.5 py-1.5 rounded-full text-[13px] font-medium text-slate-600 hover:text-slate-900 transition whitespace-nowrap">Планировщик</a>
          <a href="{{ route('ra.drivers') }}" class="px-3.5 py-1.5 rounded-full text-[13px] font-medium text-slate-600 hover:text-slate-900 transition whitespace-nowrap">Найти поездку</a>
          <a href="{{ route('ra.people') }}" class="px-3.5 py-1.5 rounded-full text-[13px] font-medium text-slate-600 hover:text-slate-900 transition whitespace-nowrap">Чаты и заявки</a>
          <span class="px-3.5 py-1.5 rounded-full bg-white text-brand text-[13px] font-semibold shadow-sm whitespace-nowrap">ИИ-помощник</span>
          <a href="{{ route('ra.home') }}#how-it-works" class="px-3.5 py-1.5 rounded-full text-[13px] font-medium text-slate-600 hover:text-slate-900 transition whitespace-nowrap">Как это работает</a>
        </nav>
        <div id="desktopHdrRight" class="flex items-center gap-2 shrink-0">
          <a href="{{ route('ra.notifications') }}" title="Уведомления" class="w-9 h-9 rounded-full bg-white/80 hover:bg-white border hairline-border text-slate-600 hover:text-slate-900 flex items-center justify-center transition">
            <i class="fa-regular fa-bell text-sm"></i>
          </a>
          <a href="{{ route('ra.chats') }}" title="Сообщения" class="w-9 h-9 rounded-full bg-white/80 hover:bg-white border hairline-border text-slate-600 hover:text-slate-900 flex items-center justify-center transition">
            <i class="fa-regular fa-comment-dots text-sm"></i>
          </a>
          <a href="{{ route('ra.account') }}" title="Профиль" class="w-9 h-9 rounded-full bg-brand-dark text-white text-xs font-bold flex items-center justify-center border-2 border-white shadow-sm">
            {{ mb_strtoupper(mb_substr(auth()->user()->name,0,1)) }}
          </a>
        </div>
        <div id="mobileHdrControls" class="hidden items-center gap-2 shrink-0">
          <button data-action="openMobileDrawer" class="w-9 h-9 rounded-full bg-slate-900/[0.04] text-slate-700 flex items-center justify-center" title="История чатов">
            <i class="fa-solid fa-clock-rotate-left text-sm"></i>
          </button>
          <button data-action="clearCurrentChat" class="px-3 py-1.5 rounded-full bg-slate-900/[0.04] hover:bg-slate-900/[0.08] text-xs font-semibold text-slate-700 transition">
            Очистить
          </button>
        </div>
      </div>
    </header>
    <div class="flex-1 flex min-h-0 overflow-hidden">
      <aside id="sidebarDesktop" class="hidden md:flex flex-col w-[260px] shrink-0 bg-white/70 border-r hairline-border p-3.5 gap-3">
        <button data-action="createNewChat" class="w-full py-2.5 px-3.5 rounded-2xl bg-brand hover:bg-brand-hover text-white text-[13px] font-semibold flex items-center justify-center gap-2 shadow-sm transition">
          <i class="fa-solid fa-plus text-xs"></i> Новый чат
        </button>
        <div class="text-[11px] font-semibold text-slate-400 uppercase tracking-wide px-2 pt-1">История диалогов</div>
        <div id="historyListDesktop" class="flex-1 overflow-y-auto no-scrollbar space-y-1">
        </div>
        <button data-action="clearCurrentChat" class="w-full py-2 px-3 rounded-2xl bg-slate-900/[0.04] hover:bg-slate-900/[0.08] text-slate-600 text-xs font-semibold flex items-center justify-center gap-1.5 transition">
          <i class="fa-regular fa-trash-can text-[11px]"></i> Очистить текущий чат
        </button>
      </aside>
      <div class="flex-1 flex flex-col min-w-0 relative">
        <main id="chatScroll" class="flex-1 overflow-y-auto px-4 sm:px-6 pt-6 pb-8">
          <div id="messagesContainer" aria-live="polite" class="max-w-[780px] mx-auto space-y-6">
          </div>
        </main>
        <div id="composerOuter" class="shrink-0 px-4 sm:px-6 pt-2 pb-4 bg-gradient-to-t from-[#f4f7f5] via-[#f4f7f5]/95 to-transparent">
          <div class="max-w-[780px] mx-auto space-y-2.5">
            <div class="flex items-center quick gap-2 overflow-x-auto no-scrollbar pb-0.5">
              <button type="button" data-action="quick" class="px-3.5 py-1.5 rounded-full bg-white hover:bg-brand-light border hairline-border hover:border-emerald-200 text-[12px] font-medium text-slate-700 hover:text-brand-dark whitespace-nowrap transition shrink-0">
                Найди поездку Тюмень → Екатеринбург
              </button>
              <button type="button" data-action="quick" class="px-3.5 py-1.5 rounded-full bg-white hover:bg-brand-light border hairline-border hover:border-emerald-200 text-[12px] font-medium text-slate-700 hover:text-brand-dark whitespace-nowrap transition shrink-0">
                Посчитай бензин до Тобольска на троих
              </button>
              <button type="button" data-action="quick" class="px-3.5 py-1.5 rounded-full bg-white hover:bg-brand-light border hairline-border hover:border-emerald-200 text-[12px] font-medium text-slate-700 hover:text-brand-dark whitespace-nowrap transition shrink-0">
                Где поесть по трассе М-5?
              </button>
              <button type="button" data-action="quick" class="px-3.5 py-1.5 rounded-full bg-white hover:bg-brand-light border hairline-border hover:border-emerald-200 text-[12px] font-medium text-slate-700 hover:text-brand-dark whitespace-nowrap transition shrink-0">
                Сделай маршрут до Сочи дешевле
              </button>
            </div>
            <form class="glass-surface composer-shadow border hairline-border rounded-[24px] p-1.5 pl-4 flex items-end gap-2 focus-within:border-brand/50 focus-within:ring-4 focus-within:ring-brand/10 transition">
              <textarea
                id="chatInput" maxlength="1500" aria-label="Запрос" required
                rows="1"
                placeholder="Спросите про маршрут, бюджет или погоду..."
                class="flex-1 bg-transparent text-[15px] text-slate-900 placeholder-slate-400 focus:outline-none py-2 max-h-32 resize-none leading-snug"
              ></textarea>
              <button type="button" data-action="voice" title="Голосовой ввод" class="w-9 h-9 rounded-full text-slate-500 hover:text-slate-800 hover:bg-slate-900/[0.05] flex items-center justify-center shrink-0 transition mb-0.5">
                <i class="fa-solid fa-microphone text-sm"></i>
              </button>
              <button type="submit" aria-label="Отправить" class="w-9 h-9 rounded-full bg-brand hover:bg-brand-hover active:scale-95 text-white flex items-center justify-center shrink-0 transition shadow-sm mb-0.5">
                <i class="fa-solid fa-arrow-up text-sm"></i>
              </button>
            </form>
            <div class="px-1.5">
              <button type="button" data-action="toggleSettingsAccordion" class="inline-flex items-center gap-1.5 text-[12px] font-medium text-slate-500 hover:text-slate-800 transition">
                <i id="accChevron" class="fa-solid fa-chevron-right text-[10px] transition-transform duration-200"></i>
                Параметры маршрута и конфиденциальность
              </button>
              <div id="settingsAcc" class="accordion-body">
                <div class="accordion-inner">
                  <div class="mt-2.5 p-4 rounded-2xl bg-white border hairline-border space-y-3 text-xs">
                    <div class="flex items-center justify-between gap-4">
                      <div>
                        <div class="font-semibold text-slate-800">Учитывать погоду Open-Meteo</div>
                        <div class="text-[11px] text-slate-400">Автоматически добавлять прогноз вдоль маршрута</div>
                      </div>
                      <label class="relative inline-block w-10 shrink-0">
                        <input id="optWeather" aria-label="Погода" type="checkbox" checked class="ios-toggle sr-only" />
                        <span class="ios-track block h-[22px] bg-slate-200 rounded-full cursor-pointer transition">
                          <span class="ios-thumb block w-[18px] h-[18px] bg-white rounded-full shadow transform translate-x-0.5 translate-y-0.5 transition"></span>
                        </span>
                      </label>
                    </div>
                    <div class="flex items-center justify-between gap-4 pt-2.5 border-t border-slate-100">
                      <div>
                        <div class="font-semibold text-slate-800">Только бесплатные дороги</div>
                        <div class="text-[11px] text-slate-400">Исключать платные участки при расчёте</div>
                      </div>
                      <label class="relative inline-block w-10 shrink-0">
                        <input id="optFreeRoads" aria-label="Бесплатные дороги" type="checkbox" class="ios-toggle sr-only" />
                        <span class="ios-track block h-[22px] bg-slate-200 rounded-full cursor-pointer transition">
                          <span class="ios-thumb block w-[18px] h-[18px] bg-white rounded-full shadow transform translate-x-0.5 translate-y-0.5 transition"></span>
                        </span>
                      </label>
                    </div>
                    <div class="flex items-center justify-between gap-4 pt-2.5 border-t border-slate-100">
                      <div>
                        <div class="font-semibold text-slate-800">Искать остановки в планировщике</div>
                        <div class="text-[11px] text-slate-400">АЗС и кафе вдоль маршрута</div>
                      </div>
                      <label class="relative inline-block w-10 shrink-0">
                        <input id="opt2gis" aria-label="Остановки" type="checkbox" checked class="ios-toggle sr-only" />
                        <span class="ios-track block h-[22px] bg-slate-200 rounded-full cursor-pointer transition">
                          <span class="ios-thumb block w-[18px] h-[18px] bg-white rounded-full shadow transform translate-x-0.5 translate-y-0.5 transition"></span>
                        </span>
                      </label>
                    </div>
                    <div class="text-slate-500">До 12 диалогов по 8 последних ответов в сессии. При подключении {{ $aiProvider }} получает запрос, историю, данные анкеты и автомобиля, а при разрешении геолокации — примерные координаты. Для прогноза координаты передаются в Open-Meteo. Не вводите личные данные.</div>
                    <div class="pt-2 border-t border-slate-100 flex items-center justify-between">
                      <a href="{{ route('ra.privacy') }}"  class="font-semibold text-brand hover:underline">Как обрабатываются данные</a>
                      <span class="text-[11px] text-slate-400">Сессия</span>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
    <nav id="androidBottomNav" class="hidden glass-surface border-t hairline-border px-2 py-2 items-center justify-around shrink-0 z-20">
      <a href="{{ route('ra.plan') }}" class="flex flex-col items-center gap-0.5 text-[10px] font-medium text-slate-500"><i class="fa-solid fa-route text-base"></i><span>Планировщик</span></a>
      <a href="{{ route('ra.drivers') }}" class="flex flex-col items-center gap-0.5 text-[10px] font-medium text-slate-500"><i class="fa-solid fa-magnifying-glass text-base"></i><span>Поиск</span></a>
      <a href="{{ route('ra.chats') }}" class="flex flex-col items-center gap-0.5 text-[10px] font-medium text-slate-500"><i class="fa-regular fa-comment-dots text-base"></i><span>Чаты</span></a>
      <button class="flex flex-col items-center gap-0.5 text-[10px] font-bold text-brand"><i class="fa-solid fa-wand-magic-sparkles text-base"></i><span>ИИ</span></button>
      <a href="{{ route('ra.account') }}" class="flex flex-col items-center gap-0.5 text-[10px] font-medium text-slate-500"><i class="fa-regular fa-user text-base"></i><span>Кабинет</span></a>
    </nav>
    <div id="mobileDrawer" role="dialog" aria-label="История" class="hidden absolute inset-0 z-40 bg-slate-900/35 backdrop-blur-sm flex">
      <div class="w-72 max-w-[82%] bg-white h-full p-4 flex flex-col gap-3 shadow-2xl">
        <div class="flex items-center justify-between">
          <span class="font-bold text-slate-900">История чатов</span>
          <button data-action="closeMobileDrawer" class="w-8 h-8 rounded-full bg-slate-100 text-slate-600 flex items-center justify-center text-xs"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <button data-action="createNewChat" class="w-full py-2.5 rounded-2xl bg-brand text-white text-xs font-semibold flex items-center justify-center gap-1.5">
          <i class="fa-solid fa-plus text-[11px]"></i> Новый чат
        </button>
        <div id="historyListMobile" class="flex-1 overflow-y-auto no-scrollbar space-y-1"></div>
      </div>
      <div class="flex-1" data-action="closeMobileDrawer"></div>
    </div>
  </div>
  <div id="plannerModal" role="dialog" aria-modal="true" aria-label="Передать в планировщик" class="hidden fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-[24px] w-full max-w-sm p-6 shadow-2xl space-y-4">
      <div class="flex items-center justify-between">
        <h3 class="text-base font-bold text-slate-900">Передать в планировщик</h3>
        <button data-action="closePlannerModal" class="w-8 h-8 rounded-full bg-slate-100 text-slate-500 hover:text-slate-900 flex items-center justify-center text-xs"><i class="fa-solid fa-xmark"></i></button>
      </div>
      <div class="p-4 rounded-2xl bg-brand-light space-y-1 text-sm">
        <div id="modalRouteTitle" class="font-bold text-slate-900"></div>
        <div id="modalRouteMeta" class="text-xs text-brand-dark font-medium"></div>
      </div>
      <p class="text-xs text-slate-500 leading-relaxed">
        Точки маршрута и параметры дорог будут переданы в планировщик. Проверьте их перед выездом.
      </p>
      <div class="flex gap-2">
        <button data-action="closePlannerModal" class="w-1/3 py-2.5 rounded-2xl bg-slate-100 text-slate-700 text-xs font-semibold">Отмена</button>
        <button data-action="confirmTransferToPlanner" class="w-2/3 py-2.5 rounded-2xl bg-brand hover:bg-brand-hover text-white text-xs font-semibold">Открыть</button>
      </div>
    </div>
  </div>
  <div id="toast" role="status" class="hidden fixed top-20 left-1/2 -translate-x-1/2 z-50 bg-slate-900/95 text-white px-4 py-2 rounded-full text-xs font-semibold shadow-xl toast-anim"></div>
</body>
</html>
