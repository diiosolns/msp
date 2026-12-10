        <footer class="footer footer-transparent1 d-print-none">
          <div class="container-xl">
            <div class="row text-center align-items-center flex-row-reverse">
              <div class="col-lg-auto ms-lg-auto">
                <nav aria-label="Footer">
                  <ul class="list-inline list-inline-dots mb-0">
                    <li class="list-inline-item">
                      <a href="{{ route('help.docs.index') }}" target="_blank" class="link-secondary" rel="noopener"> Documentation </a>
                    </li>
                    <li class="list-inline-item">
                      <a href="{{ route('tenant.subscription.index') }}" class="link-secondary">License</a>
                    </li>
                    <li class="list-inline-item">
                      <a href="{{ route('help.support') }}" target="_blank" class="link-secondary" rel="noopener"> Support </a>
                    </li>
                  </ul>
                </nav>
              </div>
              <div class="col-12 col-lg-auto mt-3 mt-lg-0">
                <ul class="list-inline list-inline-dots mb-0">
                  <li class="list-inline-item">
                    Copyright &copy; {{ date('Y') }} 
                    <a href="." class="link-secondary">{{ config('app.name', 'Microfinance') }}</a>. All rights reserved.
                  </li>
                  <li class="list-inline-item">
                    <a href="./changelog.html" class="link-secondary" rel="noopener"> v1.0 </a>
                  </li>
                </ul>
              </div>
            </div>
          </div>
        </footer>