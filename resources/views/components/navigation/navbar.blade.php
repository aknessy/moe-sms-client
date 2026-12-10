<!-- h-16 + shrink-0 keeps this band the same height as the sidebar's logo strip. -->
<!-- sticky: the page scrolls inside the column this sits in, so it holds at the top once scrolled past. -->
<div class="sticky top-0 z-20 flex shrink-0 items-center justify-between h-16 bg-base-100 border-b border-base-300">
	<div class="flex items-center pl-4 pt-2 pb-2 gap-x-4">
		<label for="menu-toggle"
			class="md:hidden mr-4 bg-[#2E7D32] text-white p-2 rounded focus:outline-none cursor-pointer">
			<svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none"
				viewBox="0 0 24 24" stroke="currentColor">
				<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
					d="M4 6h16M4 12h16M4 18h16" />
			</svg>
		</label>
		<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-6 w-6">
			<path stroke-linecap="round" stroke-linejoin="round" d="m2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />
		</svg>
    	<span class="text-base font-semibold text-base-content">Welcome, {{ $name ?? auth()->user()?->firstname ?? 'Guest' }}!</span>
	</div>
	<div class="flex items-center gap-3 pr-4 pt-2 pb-2">
		{{-- What is waiting for this account. The count is of unread notices,
		     so it clears itself as they are dealt with. --}}
		@php $waiting = auth()->check() ? \App\Models\Notification::for(auth()->user())->unread()->count() : 0; @endphp

		@php
			$recentNotices = auth()->check()
				? \App\Models\Notification::for(auth()->user())->unread()->newestFirst()->limit(30)->get()
				: collect();
		@endphp

		{{-- Hovering the bell gives a quick look at the notices; clicking it
		     goes to the full list, so that page still has a way in. --}}
		<div class="relative" data-notifications>
			<a href="{{ route('notifications') }}" title="Notifications" data-notifications-toggle aria-haspopup="true" aria-expanded="false"
			   class="relative inline-flex items-center rounded-md p-2 text-base-content/70 transition hover:bg-base-200 hover:text-base-content">
				<svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="none"
				     stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<path d="M10 5a2 2 0 1 1 4 0a7 7 0 0 1 4 6v3a4 4 0 0 0 2 3h-16a4 4 0 0 0 2 -3v-3a7 7 0 0 1 4 -6"></path>
					<path d="M9 17v1a3 3 0 0 0 6 0v-1"></path>
				</svg>
				@if ($waiting > 0)
					<span class="absolute -right-0.5 -top-0.5 inline-flex min-w-4 items-center justify-center rounded-full bg-error px-1 text-[10px] font-semibold leading-4 text-white">
						{{ $waiting > 9 ? '9+' : $waiting }}
					</span>
				@endif
			</a>

			<div data-notifications-panel
			     class="hidden absolute right-0 z-30 mt-1 w-96 max-w-[90vw] overflow-hidden rounded-lg border border-base-300 bg-white shadow-xl">
				<div class="flex items-center justify-between border-b border-base-200 px-4 py-2">
					<a href="{{ route('notifications') }}" class="text-sm font-semibold text-base-content hover:text-[#2E7D32]">Notifications</a>
					@if ($waiting > 0)
						<form method="POST" action="{{ route('notifications.read-all') }}" class="m-0">
							@csrf
							<button type="submit" class="text-xs text-[#2E7D32] hover:underline">Mark all as read</button>
						</form>
					@endif
				</div>

				@if ($recentNotices->isEmpty())
					{{-- The preview is only what is new; the page has the rest. An icon
					     says it is empty, with the words just under it. --}}
					<div class="flex flex-col items-center justify-center gap-2 bg-primary/5 px-4 py-8" role="status">
						<span class="flex h-14 w-14 items-center justify-center rounded-full bg-primary/15 text-primary">
							<svg xmlns="http://www.w3.org/2000/svg" class="h-7 w-7" viewBox="0 0 24 24" fill="none"
							     stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<path d="M10 5a2 2 0 1 1 4 0a7 7 0 0 1 4 6v3a4 4 0 0 0 2 3h-16a4 4 0 0 0 2 -3v-3a7 7 0 0 1 4 -6"></path>
								<path d="M9 17v1a3 3 0 0 0 6 0v-1"></path>
								<path d="M3 3l18 18"></path>
							</svg>
						</span>
						<span class="text-sm font-medium text-base-content/60">No new notification</span>
					</div>
				@else
					<div class="max-h-96 overflow-y-auto">
						@foreach ($recentNotices as $notice)
							{{-- Unread carries a mark and sits on white; read recedes. --}}
							<a href="{{ route('notifications.open', $notice->ulid) }}"
							   class="flex items-start gap-3 border-b border-base-200 px-4 py-3 last:border-b-0 hover:bg-base-200/60
							          {{ $notice->is_read ? 'bg-base-200/30' : 'bg-white' }}">
								<span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ $notice->is_read ? 'bg-transparent' : 'bg-[#2E7D32]' }}"></span>
								<span class="min-w-0 flex-1">
									<span class="block text-sm {{ $notice->is_read ? 'text-base-content/70' : 'font-semibold text-base-content' }}">{{ $notice->title }}</span>
									@if (filled($notice->body))
										<span class="mt-0.5 block text-xs text-base-content/60">{{ \Illuminate\Support\Str::limit($notice->body, 120) }}</span>
									@endif
									<span class="mt-0.5 block text-[11px] text-base-content/40">{{ $notice->created_at?->diffForHumans() }}</span>
								</span>
							</a>
						@endforeach
					</div>
				@endif
			</div>
		</div>

		<script>
			(function () {
				const root = document.querySelector('[data-notifications]');
				if (! root) return;

				const toggle = root.querySelector('[data-notifications-toggle]');
				const panel = root.querySelector('[data-notifications-panel]');
				let closing = null;

				const show = () => { clearTimeout(closing); panel.classList.remove('hidden'); toggle.setAttribute('aria-expanded', 'true'); };
				const hide = () => { closing = setTimeout(function () {
					panel.classList.add('hidden');
					toggle.setAttribute('aria-expanded', 'false');
				}, 200); };

				// A preview only: it opens on hover (or keyboard focus) and closes
				// when the pointer leaves. Clicking the bell follows its link to
				// the full list. The short delay lets the pointer cross the gap
				// to the panel.
				root.addEventListener('mouseenter', show);
				root.addEventListener('mouseleave', hide);
				root.addEventListener('focusin', show);
				root.addEventListener('focusout', hide);
				document.addEventListener('keydown', function (event) {
					if (event.key === 'Escape') { clearTimeout(closing); panel.classList.add('hidden'); }
				});
			})();
		</script>

		<div class="relative inline-block text-left">
			<div>
			  	<button onclick="toggleDropDownMenu('.dropdown-menu')" type="button" class="btn btn-sm btn-cta-outline gap-x-1.5" id="menu-button" aria-expanded="false" aria-haspopup="true">
					<span>Options</span>
					{{-- The officer's own photograph once they have sent one
					     in, so uploading it shows somewhere. --}}
					<img src="{{ auth()->user()?->staff?->has_photo
					              ? route('my-photo.show')
					              : Vite::asset('resources/images/avatars/avatar-1.png') }}"
					     alt="Avatar" class="rounded-full size-5 border bordr-white object-cover" />
					<svg class="-mr-1 size-5 text-base-content/40" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" data-slot="icon">
				  		<path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
					</svg>
			  	</button>
			</div>
			{{-- Rounded on every corner, with overflow-hidden so the band at
			     the top cannot square the two above it. --}}
			<div id="dropdown-menu" class="dropdown-menu hidden absolute right-0 z-10 divide-y divide-neutral-content/20 mt-2 w-60 origin-top-right overflow-hidden rounded-lg bg-[#2E7D32] ring-1 shadow-lg ring-base-content/10 focus:outline-hidden" role="menu" aria-orientation="vertical" aria-labelledby="menu-button" tabindex="-1">

				{{-- Who is signed in, and as what. A darker shade of the menu
				     itself, so it reads as a band rather than another item. --}}
				<div class="bg-[#1B5E20] px-4 py-3" role="none">
					<p class="m-0 truncate text-sm font-semibold text-neutral-content">
						{{ auth()->user()?->full_name ?: auth()->user()?->username }}
					</p>
					<p class="m-0 truncate text-xs text-neutral-content/60">
						{{ auth()->user()?->role ?: 'No role' }}
					</p>
				</div>

			  	<div class="py-1" role="none">
					<!-- Active: "bg-base-200 text-base-content outline-hidden", Not Active: "text-neutral-content/80" -->
					<a href="#" class="block items-centerpx-4 py-2 px-3 text-sm text-neutral-content hover:opacity-40 active:bg-opacity-40 focus:bg-opacity-40 hover:text-neutral-content focus:text-neutral-content active:text-neutral-content" role="menuitem" tabindex="-1" id="menu-item-0">
						<div class="flex items-center gap-x-2">
							<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" width="24" height="24" stroke-width="2"> <path d="M19.875 6.27a2.225 2.225 0 0 1 1.125 1.948v7.284c0 .809 -.443 1.555 -1.158 1.948l-6.75 4.27a2.269 2.269 0 0 1 -2.184 0l-6.75 -4.27a2.225 2.225 0 0 1 -1.158 -1.948v-7.285c0 -.809 .443 -1.554 1.158 -1.947l6.75 -3.98a2.33 2.33 0 0 1 2.25 0l6.75 3.98h-.033z"></path> <path d="M15.5 9.422c.312 .18 .503 .515 .5 .876v3.277c0 .364 -.197 .7 -.515 .877l-3 1.922a1 1 0 0 1 -.97 0l-3 -1.922a1 1 0 0 1 -.515 -.876v-3.278c0 -.364 .197 -.7 .514 -.877l3 -1.79c.311 -.174 .69 -.174 1 0l3 1.79h-.014z"></path> </svg>
							<span>Profile settings</span>
						</div>
					</a>
					{{-- Here rather than in a sidebar: every role carries the
					     navbar, so this is the one place it need not be
					     repeated per menu. --}}
					<a href="{{ route('my-photo') }}" class="block px-3 py-2 text-sm text-neutral-content hover:opacity-40 active:bg-opacity-40 focus:bg-opacity-40 hover:text-neutral-content focus:text-neutral-content active:text-neutral-content" role="menuitem" tabindex="-1" id="menu-item-1">
						<div class="flex items-center gap-x-2">
							<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" width="24" height="24" stroke-width="2">
								<path d="M15 8h.01"></path>
								<path d="M3 6a3 3 0 0 1 3 -3h12a3 3 0 0 1 3 3v12a3 3 0 0 1 -3 3h-12a3 3 0 0 1 -3 -3v-12z"></path>
								<path d="M3 16l5 -5c.928 -.893 2.072 -.893 3 0l5 5"></path>
								<path d="M14 14l1 -1c.928 -.893 2.072 -.893 3 0l3 3"></path>
							</svg>
							<span>Update photo</span>
						</div>
					</a>

					<a href="#" class="block px-3 py-2 text-sm text-neutral-content hover:opacity-40 active:bg-opacity-40 focus:bg-opacity-40 hover:text-neutral-content focus:text-neutral-content active:text-neutral-content" role="menuitem" tabindex="-1" id="menu-item-2">
						<div class="flex items-center gap-x-2">
							<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" width="24" height="24" stroke-width="2">
								<path d="M20.993 11.63a9 9 0 0 1 -9.362 9.362l9.362 -9.362z"></path>
								<path d="M12 3a9.001 9.001 0 0 1 8.166 5.211l-11.955 11.955a9 9 0 0 1 3.789 -17.166z"></path>
								<path d="M12 12l-6 6"></path>
							  </svg>
							<span>Analysis</span>
						</div>
					</a>
			  	</div>
				{{-- An administrator is a staff member first: this moves
				     them between the two views without signing out. --}}
				@if (auth()->user()?->actual_role === \App\Models\User::ADMIN_ROLE)
					<div class="py-1" role="none">
						<form method="POST"
						      action="{{ auth()->user()->in_staff_view ? route('view.admin') : route('view.staff') }}"
						      role="none">
							@csrf
							<button type="submit" class="block w-full px-4 py-2 text-left text-sm text-neutral-content hover:opacity-25 active:bg-opacity-35 focus:bg-opacity-40 hover:text-neutral-content focus:text-neutral-content active:text-neutral-content" role="menuitem" tabindex="-1" id="menu-item-switch-view">
								{{ auth()->user()->in_staff_view ? 'Switch to administrator view' : 'Switch to staff view' }}
							</button>
						</form>
					</div>
				@endif
				<div class="py-1" role="none">
					<form method="POST" action="{{ route('logout') }}" role="none">
						@csrf
						<button type="submit" class="block w-full px-4 py-2 text-left text-sm text-neutral-content hover:opacity-25 active:bg-opacity-35 focus:bg-opacity-40 hover:text-neutral-content focus:text-neutral-content active:text-neutral-content" role="menuitem" tabindex="-1" id="menu-item-3">Sign out</button>
					</form>
				</div>
			</div>
		</div>
	</div>
</div>

