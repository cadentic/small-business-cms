<!DOCTYPE html>
<html lang="en" dir="ltr">
  <head>
    <meta charset="utf-8">
    <title>Vendor agreement</title>
    <style>
      .footer
      {
        bottom: 0px;
        position: absolute;
      }
      .image
      {
        width: 100%;
        height: 130px;
      }
      .container
      {
        padding: 20px;
      }
      .page-break
      {
        page-break-after: always;
      }
      .signature
      {
        width: 100;
        height: 25;
      }
    </style>
  </head>
  <body>
    <div class="header">
      <img src="{{ public_path('assets/agreement_header.png') }}" class="image">
    </div>
    <hr>
    <div class="container">
      <h1 style="text-align: center">VENDOR AGREEMENT</h1>
      <br><br>
      <h4>
        THIS VENDOR AGEEMENT (the "Agreement") is made this _____ day of _____________, 20 __
        <br><br>
        BETWEEN:
        <br><br>
        CADENTIC®
        <br><br>
        (The Client)
        <br><br>
        OF THE FIRST PART
        <br><br>
        AND
        <br><br>
        ___________________________of______________________________________
        <br><br>
        (The 'Vendor')
        <br><br><br>
        OF THE SECOND PART
        <br><br>
      </h4>
      This agreement will be considered agreed and valid upon signature by both parties. All activities and services provided by the Vendor will be supervised by the Client’s staff as listed below and will be applicable to the following terms and conditions.
    </div>
    <div class="footer">
      <img src="{{ public_path('assets/agreement_footer.png') }}">
    </div>
    <div class="page-break"></div>
    <div class="header">
      <img src="{{ public_path('assets/agreement_header.png') }}" class="image">
    </div>
    <hr>
    <div class="container">
      <h1 style="text-align: center">TERMS OF AGREEMENT</h1>
      <br><br>
      <h2 style="text-decoration: underline">SCOPE OF ENGAGEMENT</h2>
      <br>
      The Vendor will supply the following deliverables or services to the client, pursuant to the terms of this vendor agreement:
      <br>
      Deliverables or Services to be supplied
      <br><br>
      {!! nl2br(e($description)) !!}
      <br><br>
      <h2 style="text-decoration: underline; text-align: center">RIGHT TO TERMINATE</h2>
      <br><br>
      <div style="white-space: pre-line">
        {!! nl2br(e($terminate)) !!}
      </div>
    </div>
    <div class="footer">
      <img src="{{ public_path('assets/agreement_footer.png') }}">
    </div>
    <div class="page-break"></div>
    <div class="header">
      <img src="{{ public_path('assets/agreement_header.png') }}" class="image">
    </div>
    <hr>
    <div class="container">
      <h3>Insurance</h3>
      {!! nl2br(e($insurance)) !!}
      <br><br>
      <h3>Failure to Maintain Coverage</h3>
      {!! nl2br(e($coverage)) !!}
      <br><br>
      <h3>Advance Payment</h3>
      {!! nl2br(e($advance)) !!}
      <br><br>
      <h3>Failure to make Payment</h3>
      {!! nl2br(e($failure)) !!}
      <br><br>
      <h2 style="text-align: center; text-decoration: underline">FEES</h2>
      {!! nl2br(e($fees)) !!}
      <br><br>
    </div>
    <div class="footer">
      <img src="{{ public_path('assets/agreement_footer.png') }}">
    </div>
    <div class="page-break"></div>
    <div class="header">
      <img src="{{ public_path('assets/agreement_header.png') }}" class="image">
    </div>
    <hr>
    <div class="container">
      <h3 style="text-align: center">Penalty</h3>
      <br>
      {!! nl2br(e($penalty)) !!}
      <br>
      <h1 style="text-decoration: underline">REPRESENTATIONS, WARRANTIES AND COVENANTS OF VENDOR</h1>
      <br>
      {!! nl2br(e($represent)) !!}
      <br><br>
      <h3 style="text-align: center">INSPECTIONS</h3>
      {!! nl2br(e($inspections)) !!}
    </div>
    <div class="footer">
      <img src="{{ public_path('assets/agreement_footer.png') }}">
    </div>
    <div class="page-break"></div>
    <div class="header">
      <img src="{{ public_path('assets/agreement_header.png') }}" class="image">
    </div>
    <hr>
    <div class="container">
      <h3 style="text-align: center">INDEMNIFICATION</h3>
      {!! nl2br(e($idemnification)) !!}
      <br><br>
      <h3 style="text-align: center">CONFIDENTIALITY</h3>
      {!! nl2br(e($confidentiality)) !!}
    </div>
    <div class="footer">
      <img src="{{ public_path('assets/agreement_footer.png') }}">
    </div>
    <div class="page-break"></div>
    <div class="header">
      <img src="{{ public_path('assets/agreement_header.png') }}" class="image">
    </div>
    <hr>
    <div class="container">
      <h3 style="text-align: center">EXCUSE OF PERFORMANCE</h3>
      {!! nl2br(e($excuse)) !!}
      <br><br>
      <h3 style="text-align: center">INDEPENDENT VENDORS</h3>
      {!! nl2br(e($vendor)) !!}
      <br><br>
      <h3 style="text-align: center">WAIVER</h3>
      {!! nl2br(e($waiver)) !!}
      <br><br>
      <h3 style="text-align: center">MISCELLANEOUS</h3>
      {!! nl2br(e($miscellaneous)) !!}
    </div>
    <div class="footer">
      <img src="{{ public_path('assets/agreement_footer.png') }}">
    </div>
    <div class="page-break"></div>
    <div class="header">
      <img src="{{ public_path('assets/agreement_header.png') }}" class="image">
    </div>
    <hr>
    <div class="container">
      <h3 style="text-align: center">SEVERABILITY</h3>
      {!! nl2br(e($severability)) !!}
      <br><br>
      <h3 style="text-align: center">SUBCONTRACTS AND ASSIGNMENT</h3>
      {!! nl2br(e($subcontract)) !!}
      <br><br>
      <h2 style="text-align: center; text-decoration: underline">BUSINESS NON-DISCLOSURE AGREEMENT (NDA)</h2>
      This Agreement made on this Wednesday day of   ...12th February  2019   (the ‘Effective Date’)
      <br>
      <h3 style="text-decoration: underline">BETWEEN</h3>
      Details of Disclosing Party, Bell Vue Clinic having its Registered Office at 9, Dr U.N. Brahmachari (Formerly Loudon Street), Kolkata 700017. Herein after referred to as the "Disclosing Party"
      <br>
      <h3 style="text-decoration: underline">AND</h3>
      Details of Receiving Party, Cadentic LP.110/36/3 manashbhumi manickpur Po.Italagacha kolkata - 700079 {"\n"}(Hereinafter referred to, individually, as the “Party” and collectively, as the “Parties”)
      <br>
      <h3 style="text-decoration: underline">Background:</h3>
      i) The Parties are, or will be, evaluating, discussing and negotiating a potential contractual relationship concerning the Oracle Database. Maintenance Services  (the ‘Project’).<br>
      ii) The Parties may, in these evaluations, discussions and negotiations, disclose to each other information that is technically and /or commercially confidential.<br>
      iii) The Parties have agreed that disclosure and use of such technical and/or commercial confidential information shall be made and on the terms and conditions of this Agreement.
      <br><br>
    </div>
    <div class="footer">
      <img src="{{ public_path('assets/agreement_footer.png') }}">
    </div>
    <div class="page-break"></div>
    <div class="header">
      <img src="{{ public_path('assets/agreement_header.png') }}" class="image">
    </div>
    <hr>
    <div class="container">
      <h2 style="text-decoration: underline">Now it is agreed as follows:</h2>
      <h5 style="text-decoration: underline">1.1 Definition:</h5>
      {!! nl2br(e($definition)) !!}
    </div>
    <div class="footer">
      <img src="{{ public_path('assets/agreement_footer.png') }}">
    </div>
    <div class="page-break"></div>
    <div class="header">
      <img src="{{ public_path('assets/agreement_header.png') }}" class="image">
    </div>
    <hr>
    <div class="container">
      <h5 style="text-decoration: underline">2.1 Non-Disclosure of Confidential Information:</h5>
      {!! nl2br(e($nondisclosure)) !!}
      <br><br>
      <h5 style="text-decoration: underline">3.1 Use of Confidential Information:</h5>
      {!! nl2br(e($use)) !!}
      <br><br>
      <h5 style="text-decoration: underline">4.1 Permitted Disclosure of Confidential Information:</h5>
      {!! nl2br(e($permitted)) !!}
      <br><br>
    </div>
    <div class="footer">
      <img src="{{ public_path('assets/agreement_footer.png') }}">
    </div>
    <div class="page-break"></div>
    <div class="header">
      <img src="{{ public_path('assets/agreement_header.png') }}" class="image">
    </div>
    <hr>
    <div class="container">
      <h5 style="text-decoration: underline">5.1 Copying and Return of Furnished Instruments:</h5>
      {!! nl2br(e($return)) !!}
      <br><br>
      <h5 style="text-decoration: underline">6.1 Non-Disclosure of Negotiations:</h5>
      {!! nl2br(e($negotiation)) !!}
      <br><br>
      <h5 style="text-decoration: underline">7.1 Term and Termination:</h5>
      {!! nl2br(e($term)) !!}
      <br><br>
    </div>
    <div class="footer">
      <img src="{{ public_path('assets/agreement_footer.png') }}">
    </div>
    <div class="page-break"></div>
    <div class="header">
      <img src="{{ public_path('assets/agreement_header.png') }}" class="image">
    </div>
    <hr>
    <div class="container">
      <h5 style="text-decoration: underline">8.1 Intellectual Property Rights:</h5>
      {!! nl2br(e($rights)) !!}
      <br><br>
      <h5 style="text-decoration: underline">9.1 Future Agreements:</h5>
      {!! nl2br(e($future)) !!}
      <br><br>
      <h5 style="text-decoration: underline">10.1 Amendments:</h5>
      {!! nl2br(e($amendments)) !!}
      <br><br>
      <h5 style="text-decoration: underline">11.1 Severance:</h5>
      {!! nl2br(e($severance)) !!}
      <br><br>
      <h5 style="text-decoration: underline">12.1 Governing Law::</h5>
      {!! nl2br(e($law)) !!}
    </div>
    <div class="footer">
      <img src="{{ public_path('assets/agreement_footer.png') }}">
    </div>
    <div class="page-break"></div>
    <div class="header">
      <img src="{{ public_path('assets/agreement_header.png') }}" class="image">
    </div>
    <hr>
    <div class="container">
      <h5 style="text-decoration: underline">13.1 General:</h5>
      {!! nl2br(e($general)) !!}
      <br><br>
    </div>
    <div class="footer">
      <img src="{{ public_path('assets/agreement_footer.png') }}">
    </div>
    <div class="page-break"></div>
    <div class="header">
      <img src="{{ public_path('assets/agreement_header.png') }}" class="image">
    </div>
    <hr>
    <div class="container">
      IN WITNESS WHEREOF, this Agreement is made effective as of the date first written above.
      <br><br>
      Vendor’s signature below acknowledges Vendor’s agreement to the terms and conditions of this Agreement.
      <br><br>
      AGREED AND ACCEPTED BY VENDOR:
      <br><br>
      <strong>For  and  on  behalf  of Disclosing Party</strong>
      <br><br>
      Sign:
      <br><br>
      Name:
      <br><br>
      Address:
      <br><br>
      <strong>For  and  on  behalf  of Receiving Party</strong>
      <br><br>
      Sign: <img src="{{$sign}}" alt="signature" class="signature">
      <br><br>
      Name: {{ $name }}
      <br><br>
      Address: {{ $address }}
      <br><br><br><br>
      Date: {{ $accepted_on }}
      <br><br>
      <small>Accepted online on {{ $accepted_on }} from {{ $accepted_ip }}, agreement version {{ $agreement_version }}. Approved on {{ $approved_on }}.</small>
    </div>
    <div class="footer">
      <img src="{{ public_path('assets/agreement_footer.png') }}">
    </div>
  </body>
</html>
