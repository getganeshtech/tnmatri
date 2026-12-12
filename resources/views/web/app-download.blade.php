@once
    <style>
        .home-app-download {
            display: grid;
            grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
            align-items: center;
            gap: clamp(1.5rem, 4vw, 3rem);
            margin-block: clamp(2rem, 5vw, 4rem);
            padding: clamp(1.5rem, 5vw, 4rem);
            overflow: hidden;
            border-radius: 1.5rem;
            background: linear-gradient(120deg, #411d35, #652d49 72%, #813e55);
            color: #fff9f4;
        }

        .home-app-download h2 {
            max-width: 18ch;
            font-size: clamp(1.65rem, 4vw, 3rem);
            line-height: 1.14;
        }

        .home-app-download-copy > p {
            max-width: 38ch;
            margin-top: .85rem;
            color: #f3dce7;
        }

        .home-app-stores {
            display: flex;
            flex-wrap: wrap;
            gap: .75rem;
            margin: 1.5rem 0 0;
            padding: 0;
            list-style: none;
        }

        .home-app-stores li {
            display: flex;
            align-items: center;
            gap: .625rem;
            min-width: min(10rem, 100%);
            padding: .65rem .85rem;
            border: 1px solid #fce3dd54;
            border-radius: .85rem;
            background: #fff5f011;
        }

        .home-app-store-icon {
            width: 1.5rem;
            height: 1.5rem;
            flex: none;
            color: #ffd8b9;
        }

        .home-app-store-platform,
        .home-app-store-status,
        .home-app-stores a {
            display: block;
        }

        .home-app-store-platform {
            color: #f3dce7;
            font-size: .75rem;
        }

        .home-app-store-status,
        .home-app-stores a {
            color: inherit;
            font-weight: 650;
        }

        .home-app-stores a:focus-visible {
            outline-color: #ffd8b9;
        }

        .home-app-download-art {
            display: grid;
            place-items: center;
            padding: .5rem 1rem;
            background: radial-gradient(ellipse closest-side, #ffbd9166, transparent);
        }

        .home-app-phone {
            width: min(11.5rem, 90%);
            padding: .4rem;
            border: 1px solid #ffdac295;
            border-radius: 1.75rem;
            background: #2e1727;
            box-shadow: 0 1rem 2rem #2e17276b;
            transform: rotate(9deg);
        }

        .home-app-phone-screen {
            display: grid;
            justify-items: center;
            gap: .45rem;
            padding: .45rem;
            border-radius: 1.3rem;
            background: #fff9f4;
        }

        .home-app-phone-photo {
            width: 100%;
            aspect-ratio: 4 / 5;
            border-radius: .85rem;
            background: url("{{ asset('matrimony-courtyard.webp') }}") center / cover, linear-gradient(150deg, #f3c8ac, #814059);
        }

        .home-app-phone-home {
            width: 32%;
            height: .22rem;
            border-radius: 1rem;
            background: #d1b5c4;
        }

        @media (max-width: 680px) {
            .home-app-download {
                grid-template-columns: minmax(0, 1fr);
            }

            .home-app-download-art {
                display: none;
            }

            .home-app-stores li {
                flex: 1 1 8rem;
                min-width: 0;
            }
        }
    </style>
@endonce

@php
    $stores = [
        ['url' => config('matrimony.app_store_urls.android'), 'icon' => 'heroicon-o-device-phone-mobile', 'platform' => 'Android', 'label' => 'Get It on Google Play'],
        ['url' => config('matrimony.app_store_urls.ios'), 'icon' => 'heroicon-o-device-tablet', 'platform' => 'iPhone and iPad', 'label' => 'Download on the App Store'],
    ];
@endphp

<section class="shell home-app-download" aria-labelledby="home-app-download-title">
    <div class="home-app-download-copy">
        <h2 id="home-app-download-title">Tamizhan Matrimony on Your Phone</h2>
        <p>Browse profiles, revisit your shortlist, and keep track of your interests on your phone.</p>
        <ul class="home-app-stores">
            @foreach($stores as $store)
                <li>
                    <x-dynamic-component :component="$store['icon']" class="home-app-store-icon" width="24" height="24" aria-hidden="true" />
                    <div>
                        <span class="home-app-store-platform">{{ $store['platform'] }}</span>
                        @if(filled($store['url']))
                            <a href="{{ $store['url'] }}">{{ $store['label'] }}</a>
                        @else
                            <span class="home-app-store-status">Coming Soon</span>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </div>

    <div class="home-app-download-art" aria-hidden="true">
        <div class="home-app-phone">
            <div class="home-app-phone-screen">
                <span class="home-app-phone-photo"></span>
                <span class="home-app-phone-home"></span>
            </div>
        </div>
    </div>
</section>
